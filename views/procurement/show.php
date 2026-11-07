<?php
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var list<\App\Models\AppProcurementGateInstance> $gates
 * @var list<\App\Models\AppProcurementComment> $comments
 * @var list<\App\Models\AppProcurementAttachment> $attachments
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var bool $canDecideGates
 * @var bool $canTransition
 * @var bool $canExportPdf
 * @var bool $aiAvailable
 */

$blueprintSnapshot = $procurement->blueprintSnapshot;
$intakeSchema = is_array($blueprintSnapshot['intake_form_schema'] ?? null) ? $blueprintSnapshot['intake_form_schema'] : [];
$intakeLabels = [];
foreach ($intakeSchema as $field) {
    $k = (string) ($field['key'] ?? '');
    if ($k !== '') {
        $intakeLabels[$k] = (string) ($field['label'] ?? $k);
    }
}

// Gates nach Stage gruppieren
$gatesByStage = [];
$conditionsList = [];
foreach ($gates as $gate) {
    $gatesByStage[$gate->stageOrder . '|' . $gate->stageTitle][] = $gate;
    if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
        $conditionsList[] = [
            'gate_title' => $gate->gateTitle,
            'decided_by' => $gate->decidedByName ?? 'Prüfer',
            'text'       => $gate->conditionsText,
        ];
    }
}
?>
<div class="mb-3 flex-between">
    <a href="/app-procurement" class="btn btn-outline btn-sm">&larr; Zurück zur Verfahrensübersicht</a>
    <div class="d-flex gap-2">
        <?php if ($canExportPdf): ?>
            <a href="/app-procurement/<?= e((string) $procurement->id) ?>/pdf" class="btn btn-primary btn-sm">
                <?= svg_icon('file-text') ?> Vollständiges Beschaffungs- &amp; Revisions-PDF erzeugen
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Dossier-Kopfbereich -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <code><?= e($procurement->requestNumber) ?></code>
                <span class="badge <?= e($procurement->status->badgeClass()) ?>">
                    <?= e($procurement->status->label()) ?>
                </span>
                <span class="badge badge-secondary">
                    <?= e($procurement->deploymentModel->label()) ?>
                </span>
            </div>
            <h1 class="h3 mb-0">
                <?= e($procurement->applicationName) ?>
                <?php if ($procurement->targetVersion): ?>
                    <span class="text-muted">(<?= e($procurement->targetVersion) ?>)</span>
                <?php endif; ?>
                &ndash; <span class="font-weight-normal"><?= e($procurement->vendorName) ?></span>
            </h1>
            <div class="text-muted small mt-1"><?= e($procurement->title) ?></div>
        </div>
        <div class="text-right">
            <div class="small text-muted">Geschätzter 3-Jahres-TCO</div>
            <div class="h4 mb-0"><?= e(number_format($procurement->calculateThreeYearTco(), 2, ',', '.')) ?> <?= e($procurement->currency) ?></div>
            <div class="small text-muted">
                Einmalig: <?= e($procurement->estimatedOneTimeCost !== null ? number_format($procurement->estimatedOneTimeCost, 2, ',', '.') . ' €' : '0,00 €') ?>
                &middot; Laufend: <?= e($procurement->estimatedAnnualCost !== null ? number_format($procurement->estimatedAnnualCost, 2, ',', '.') . ' € p.a.' : '0,00 € p.a.') ?>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="grid-stats">
            <div>
                <div class="small text-muted">Antragsteller</div>
                <strong><?= e($procurement->requesterName ?? ('User #' . $procurement->requesterUserId)) ?></strong>
            </div>
            <div>
                <div class="small text-muted">Business Owner (Fachverantwortung)</div>
                <strong><?= e($procurement->businessOwnerName ?? 'Nicht zugewiesen') ?></strong>
            </div>
            <div>
                <div class="small text-muted">Technical Owner (App-Admin)</div>
                <strong><?= e($procurement->technicalOwnerName ?? 'Nicht zugewiesen') ?></strong>
            </div>
            <div>
                <div class="small text-muted">Nutzeranzahl &amp; Kostenstelle</div>
                <strong>
                    <?= e($procurement->estimatedUsersCount !== null ? $procurement->estimatedUsersCount . ' Nutzer' : 'k. A.') ?>
                    <?= $procurement->costCenter ? ' (' . e($procurement->costCenter) . ')' : '' ?>
                </strong>
            </div>
        </div>

        <?php if ($procurement->hasLinkedTransitionArtifacts()): ?>
            <div class="mt-3 p-3" style="background:#ecfdf5;border:1px solid #6ee7b7;border-radius:6px;">
                <strong style="color:#065f46;">✓ Go-Live Transition abgeschlossen – Verknüpfte Betriebs-Artefakte:</strong>
                <div class="d-flex gap-3 mt-1 flex-wrap">
                    <?php if ($procurement->linkedCmdbCiId !== null): ?>
                        <a href="/cmdb/<?= e((string) $procurement->linkedCmdbCiId) ?>" class="badge badge-success">
                            CMDB Configuration Item #<?= e((string) $procurement->linkedCmdbCiId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedContractId !== null): ?>
                        <a href="/contracts/<?= e((string) $procurement->linkedContractId) ?>" class="badge badge-success">
                            SAM Vertrag #<?= e((string) $procurement->linkedContractId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedLicenseId !== null): ?>
                        <a href="/licenses" class="badge badge-success">
                            SAM Lizenzpool #<?= e((string) $procurement->linkedLicenseId) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($procurement->linkedChangeTicketId !== null): ?>
                        <a href="/tickets/<?= e((string) $procurement->linkedChangeTicketId) ?>" class="badge badge-info">
                            Rollout-Change Ticket #<?= e((string) $procurement->linkedChangeTicketId) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Konsolidierte Betriebsauflagen (falls vorhanden) -->
<?php if ($conditionsList !== []): ?>
    <div class="card mb-4" style="border:2px solid #f59e0b;background:#fffbeb;">
        <div class="card-header" style="background:#fef3c7;">
            <h3 class="h5 mb-0" style="color:#92400e;">⚠️ Verbindliche Betriebsauflagen aus den Fachbereichs-Gates (ISB / DSB / BR / Architektur)</h3>
        </div>
        <div class="card-body">
            <ul class="mb-0">
                <?php foreach ($conditionsList as $cond): ?>
                    <li class="mb-2">
                        <strong><?= e($cond['gate_title']) ?> (<?= e($cond['decided_by']) ?>):</strong>
                        <?= nl2br(e($cond['text'])) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Zentraler Hersteller-Dokumentenpool (TOMs, AVV, Angebote, Zertifikate) -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h2 class="h4 mb-0">Zentraler Hersteller-Dokumentenpool (TOMs, AVV, Zertifikate, Angebote)</h2>
            <small class="text-muted">
                Hochgeladene Dokumente werden lokal indexiert (SHA-256) und stehen allen nachfolgenden Fachbereichs-Prüfern (z. B. ISB für TOM-Prüfung, DSB für AVV-Prüfung) zur KI-gestützten Checklisten-Vorbefüllung zur Verfügung.
            </small>
        </div>
    </div>
    <div class="card-body">
        <?php if ($attachments !== []): ?>
            <div class="table-responsive mb-3">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Dokumentkategorie</th>
                            <th>Dateiname</th>
                            <th>KI-Textextraktion</th>
                            <th>SHA-256 Prüfsumme</th>
                            <th>Hochgeladen von</th>
                            <th class="text-right">Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attachments as $att): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= e($att->documentCategory->badgeClass()) ?>">
                                        <?= e($att->documentCategory->label()) ?>
                                    </span>
                                </td>
                                <td class="font-weight-bold"><?= e($att->originalFilename) ?></td>
                                <td>
                                    <?php if ($att->hasExtractedText()): ?>
                                        <span class="badge badge-success">✓ Für KI-Gate-Analyse bereit</span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">Binärdatei</span>
                                    <?php endif; ?>
                                </td>
                                <td><code class="small"><?= e(substr($att->sha256Hash, 0, 16)) ?>…</code></td>
                                <td class="small text-muted"><?= e($att->uploadedByName ?? ('User #' . $att->uploadedByUserId)) ?></td>
                                <td class="text-right">
                                    <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $att->id) ?>/download" class="btn btn-outline btn-sm">
                                        Herunterladen
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted mb-3">Noch keine Herstellerunterlagen (TOMs, AVV, Produktblätter) hinterlegt.</p>
        <?php endif; ?>

        <!-- Upload-Formular -->
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/attachments" enctype="multipart/form-data"
              style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:0.85rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0" style="min-width:260px;">
                <label class="small font-weight-bold" for="up_doc_cat">Dokumentkategorie (z. B. TOMs für ISB, AVV für DSB)</label>
                <select id="up_doc_cat" name="document_category" class="form-control form-control-sm">
                    <?php foreach ($documentCategories as $cat): ?>
                        <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0 flex-grow-1">
                <label class="small font-weight-bold" for="up_doc_file">Herstellerunterlage auswählen (PDF, TXT, MD, DOCX, HTML)</label>
                <input type="file" id="up_doc_file" name="document" class="form-control form-control-sm" required>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm">
                + Unterlage hochladen &amp; für KI-Prüfung indexieren
            </button>
        </form>
    </div>
</div>

<!-- Phasen (Stages) & Fachbereichs-Prüf-Gates -->
<h2 class="h4 mb-3">Prozess-Phasen &amp; Fachbereichs-Prüf-Gates</h2>
<?php foreach ($gatesByStage as $stageKey => $stageGates): ?>
    <?php
    $parts = explode('|', $stageKey, 2);
    $stageTitle = $parts[1] ?? $stageKey;
    ?>
    <div class="card mb-4">
        <div class="card-header">
            <h3 class="h5 mb-0"><?= e($stageTitle) ?></h3>
        </div>
        <div class="card-body">
            <?php foreach ($stageGates as $gate): ?>
                <div class="card mb-3" style="border:1px solid var(--border-color,#cbd5e1);padding:1rem;">
                    <div class="flex-between mb-2">
                        <div>
                            <h4 class="h5 mb-1">
                                <?= e($gate->gateTitle) ?>
                                <span class="badge <?= e($gate->status->badgeClass()) ?> ml-2">
                                    <?= e($gate->status->label()) ?>
                                </span>
                                <?php if ($gate->aiAssisted): ?>
                                    <span class="badge badge-info">✨ KI-unterstützt vorbereitet</span>
                                <?php endif; ?>
                            </h4>
                            <div class="small text-muted">
                                Zuständig: <code><?= e($gate->assigneeType) ?>: <?= e($gate->assigneeValue) ?></code>
                                <?php if ($gate->dependsOnGateKeys !== []): ?>
                                    &middot; Voraussetzung: <code><?= e(implode(', ', $gate->dependsOnGateKeys)) ?></code>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($canDecideGates && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                            <div>
                                <button type="button"
                                        class="btn btn-secondary btn-sm btn-ai-gate-prefill"
                                        data-proc-id="<?= e((string) $procurement->id) ?>"
                                        data-gate-id="<?= e((string) $gate->id) ?>">
                                    ✨ Gate-Checkliste aus Dokumenten (z. B. TOMs / AVV) per KI vorbefüllen
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div id="ai-gate-status-<?= e((string) $gate->id) ?>" class="small text-info mb-2" style="display:none;"></div>

                    <?php if ($gate->status === \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                        <p class="text-muted small mb-0">
                            <em>Dieses Prüf-Gate wurde aufgrund der Antragsdaten automatisch als „Nicht erforderlich“ übersprungen.</em>
                        </p>
                    <?php elseif ($canDecideGates && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                        <!-- Interaktives Prüf- & Freigabeformular für das aktive Fachbereichs-Gate -->
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/decide" class="mt-2">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="ai_assisted" id="ai_assisted_<?= e((string) $gate->id) ?>" value="<?= $gate->aiAssisted ? '1' : '0' ?>">
                            <input type="hidden" name="ai_source_attachment_ids" id="ai_sources_<?= e((string) $gate->id) ?>" value="<?= e(implode(',', $gate->aiSourceAttachmentIds)) ?>">

                            <?php foreach ($gate->formSchema as $field): ?>
                                <?php
                                $fKey   = (string) ($field['key'] ?? '');
                                $fLabel = (string) ($field['label'] ?? $fKey);
                                $fType  = (string) ($field['type'] ?? 'text');
                                $fReq   = (bool) ($field['required'] ?? false);
                                $fOpts  = is_array($field['options'] ?? null) ? $field['options'] : [];
                                $curVal = (string) ($gate->formData[$fKey] ?? '');
                                ?>
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>">
                                        <?= e($fLabel) ?> <?= $fReq ? '*' : '' ?>
                                    </label>
                                    <?php if ($fType === 'select'): ?>
                                        <select id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                name="gate_field_<?= e($fKey) ?>"
                                                class="form-control form-control-sm"
                                                <?= $fReq ? 'required' : '' ?>>
                                            <option value="">– Bitte bewerten –</option>
                                            <?php foreach ($fOpts as $opt): ?>
                                                <?php $oVal = (string) ($opt['value'] ?? ''); ?>
                                                <option value="<?= e($oVal) ?>" <?= $curVal === $oVal ? 'selected' : '' ?>>
                                                    <?= e((string) ($opt['label'] ?? $oVal)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($fType === 'textarea'): ?>
                                        <textarea id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                  name="gate_field_<?= e($fKey) ?>"
                                                  class="form-control form-control-sm"
                                                  rows="2"
                                                  <?= $fReq ? 'required' : '' ?>><?= e($curVal) ?></textarea>
                                    <?php else: ?>
                                        <input type="text"
                                               id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                               name="gate_field_<?= e($fKey) ?>"
                                               class="form-control form-control-sm"
                                               value="<?= e($curVal) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php endif; ?>
                                    <small class="text-info d-block" id="gquote_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"></small>
                                </div>
                            <?php endforeach; ?>

                            <div class="grid-two-col mt-3">
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gcond_<?= e((string) $gate->id) ?>">
                                        Verbindliche Betriebsauflagen des Fachbereichs (erscheint hervorgehoben im Abschluss-PDF)
                                    </label>
                                    <textarea id="gcond_<?= e((string) $gate->id) ?>"
                                              name="conditions_text"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="z. B. SAML-2.0 SSO Pflicht; Speicherung ausschließlich in EU-Region..."><?= e($gate->conditionsText ?? '') ?></textarea>
                                </div>
                                <div class="form-group mb-2">
                                    <label class="small font-weight-bold" for="gcomm_<?= e((string) $gate->id) ?>">
                                        Prüfvermerk / Begründung
                                    </label>
                                    <textarea id="gcomm_<?= e((string) $gate->id) ?>"
                                              name="decision_comment"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="Ergänzende Hinweise zur Prüfung..."><?= e($gate->decisionComment ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2" style="border-top:1px solid var(--border-color,#e2e8f0);">
                                <div class="d-flex align-items-center gap-2">
                                    <label class="small font-weight-bold mb-0" for="gdec_<?= e((string) $gate->id) ?>">Votum / Entscheidung:</label>
                                    <select id="gdec_<?= e((string) $gate->id) ?>" name="decision_status" class="form-control form-control-sm" style="max-width:260px;">
                                        <option value="approved">Freigegeben (Ohne Auflagen)</option>
                                        <option value="approved_with_conditions">Freigegeben mit Betriebsauflagen</option>
                                        <option value="clarification_required">Rückfrage an Antragsteller</option>
                                        <option value="rejected">Abgelehnt (Veto)</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    Gate-Entscheidung verbindlich dokumentieren
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <!-- Schreibgeschützte Anzeige abgeschlossener oder wartender Gates -->
                        <?php if ($gate->formData !== []): ?>
                            <div class="mt-2">
                                <?php foreach ($gate->formSchema as $field): ?>
                                    <?php
                                    $fKey   = (string) ($field['key'] ?? '');
                                    $fLabel = (string) ($field['label'] ?? $fKey);
                                    $ans    = (string) ($gate->formData[$fKey] ?? '–');
                                    ?>
                                    <div class="small mb-1">
                                        <strong><?= e($fLabel) ?>:</strong> <?= e($ans) ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->conditionsText): ?>
                            <div class="small mt-2 p-2" style="background:#fffbeb;border-left:3px solid #f59e0b;">
                                <strong>Auflagen:</strong> <?= nl2br(e($gate->conditionsText)) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->decidedAt !== null): ?>
                            <div class="small text-muted mt-2">
                                Entschieden durch <strong><?= e($gate->decidedByName ?? ('User #' . $gate->decidedByUserId)) ?></strong> am <?= e($gate->decidedAt->format('d.m.Y H:i')) ?>
                                <?= $gate->decisionComment ? ' – „' . e($gate->decisionComment) . '“' : '' ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<!-- 1-Klick Go-Live Transition Cockpit (CMDB + SAM + Change) -->
<?php if ($canTransition && $procurement->status->allowsTransition() && !$procurement->status->isTerminal()): ?>
    <div class="card mb-4" style="border:2px solid #10b981;background:#ecfdf5;">
        <div class="card-header" style="background:#d1fae5;">
            <h2 class="h4 mb-0" style="color:#065f46;">🚀 1-Klick Go-Live Transition (CMDB, SAM-Vertrag, Lizenzpool &amp; Rollout-Change)</h2>
        </div>
        <div class="card-body">
            <p class="small mb-3" style="color:#065f46;">
                Alle erforderlichen Fachbereichs-Gates wurden positiv abgeschlossen. Überführen Sie die neue Anwendung jetzt per 1-Klick atomar in den regulären IT-Betrieb. Das System erzeugt dabei auch automatisch das archivierte Abschluss-PDF-Dossier.
            </p>
            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/transition">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="grid-two-col">
                    <div>
                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_cmdb_ci" value="1" checked>
                            CMDB Configuration Item (`CI#`) automatisch anlegen
                        </label>
                        <div class="form-group mb-3">
                            <label class="small">CMDB-Kritikalitätseinstufung</label>
                            <select name="cmdb_criticality" class="form-control form-control-sm">
                                <option value="low">Niedrig (Low)</option>
                                <option value="medium" selected>Mittel (Medium)</option>
                                <option value="high">Hoch (High)</option>
                                <option value="critical">Geschäftskritisch (Critical)</option>
                            </select>
                        </div>

                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_sam_contract" value="1" checked>
                            Vertrag im Vertragsmanagement (`CTR#`) mit Kündigungswecker anlegen
                        </label>
                    </div>
                    <div>
                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_sam_license_pool" value="1" checked>
                            Software-Lizenzpool im SAM anlegen (<?= e((string) ($procurement->estimatedUsersCount ?? 1)) ?> Lizenzen)
                        </label>
                        <div class="form-group mb-3">
                            <label class="small">Lizenzmetrik</label>
                            <select name="license_metric" class="form-control form-control-sm">
                                <option value="named_user">Named User</option>
                                <option value="concurrent_user">Concurrent User</option>
                                <option value="subscription">Enterprise Subscription</option>
                                <option value="per_instance">Pro Instanz / Server</option>
                            </select>
                        </div>

                        <label class="d-block mb-2 font-weight-bold">
                            <input type="checkbox" name="create_rollout_change" value="1" checked>
                             Technischen Rollout-Change (`CHG#`) für die Einführung eröffnen
                        </label>
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-2">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> Go-Live Transition jetzt ausführen &amp; Abschluss-PDF archivieren
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Fachfragebogen (Intake-Daten) & Rückfragen/Kommentare -->
<div class="grid-two-col mb-5">
    <div class="card">
        <div class="card-header">
            <h3 class="h5 mb-0">Angaben aus dem Erstantrag (Intake-Fragebogen)</h3>
        </div>
        <div class="card-body">
            <?php if ($procurement->intakeData === []): ?>
                <p class="text-muted mb-0">Keine zusätzlichen Intake-Felder erfasst.</p>
            <?php else: ?>
                <?php foreach ($procurement->intakeData as $k => $v): ?>
                    <div class="mb-2 pb-2" style="border-bottom:1px solid var(--border-color,#f1f5f9);">
                        <div class="small text-muted font-weight-bold"><?= e($intakeLabels[$k] ?? (string) $k) ?></div>
                        <div><?= is_scalar($v) ? nl2br(e((string) $v)) : e((string) json_encode($v, JSON_UNESCAPED_UNICODE)) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="h5 mb-0">Rückfragen, Stellungnahmen &amp; Verfahrenskommunikation</h3>
        </div>
        <div class="card-body">
            <?php if ($comments !== []): ?>
                <div class="mb-3">
                    <?php foreach ($comments as $c): ?>
                        <div class="mb-2 p-2" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                            <div class="flex-between small text-muted mb-1">
                                <strong><?= e($c->authorName ?? ('User #' . $c->userId)) ?></strong>
                                <span><?= e($c->createdAt->format('d.m.Y H:i')) ?></span>
                            </div>
                            <div class="small"><?= nl2br(e($c->body)) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/comments">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group mb-2">
                    <textarea name="body" class="form-control form-control-sm" rows="2" required placeholder="Rückfrage an Antragsteller oder fachlichen Prüfhinweis verfassen..."></textarea>
                </div>
                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-secondary btn-sm">Nachricht speichern</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    document.querySelectorAll('.btn-ai-gate-prefill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var procId = btn.getAttribute('data-proc-id');
            var gateId = btn.getAttribute('data-gate-id');
            var statusBox = document.getElementById('ai-gate-status-' + gateId);
            if (statusBox) {
                statusBox.style.display = 'block';
                statusBox.textContent = '✨ KI analysiert hochgeladene Herstellerunterlagen (TOMs, AVV, Zertifikate, Angebote) für dieses Prüf-Gate...';
            }
            btn.disabled = true;

            var fd = new FormData();
            fd.append('_csrf_token', '<?= e(\App\Core\Session::getCsrfToken()) ?>');

            fetch('/api/app-procurement/' + procId + '/gates/' + gateId + '/ai-prefill', {
                method: 'POST',
                body: fd
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                btn.disabled = false;
                if (!res.success) {
                    if (statusBox) statusBox.textContent = 'Hinweis: ' + (res.error || 'KI-Analyse fehlgeschlagen.');
                    return;
                }
                var payload = res.data || {};
                var fields = payload.suggested_fields || {};
                var quotes = payload.field_sources || {};
                var count = 0;

                Object.keys(fields).forEach(function (fKey) {
                    var el = document.getElementById('gf_' + gateId + '_' + fKey);
                    if (el && fields[fKey] !== null && fields[fKey] !== '') {
                        el.value = fields[fKey];
                        el.style.borderColor = '#3b82f6';
                        count++;
                    }
                    var qEl = document.getElementById('gquote_' + gateId + '_' + fKey);
                    if (qEl && quotes[fKey]) {
                        qEl.textContent = '✨ KI-Befund aus Herstellerunterlage: ' + quotes[fKey];
                    }
                });

                if (payload.suggested_conditions) {
                    var condEl = document.getElementById('gcond_' + gateId);
                    if (condEl && !condEl.value.trim()) {
                        condEl.value = payload.suggested_conditions;
                        condEl.style.borderColor = '#f59e0b';
                    }
                }

                var aiAssistedEl = document.getElementById('ai_assisted_' + gateId);
                if (aiAssistedEl) aiAssistedEl.value = '1';

                var aiSourcesEl = document.getElementById('ai_sources_' + gateId);
                if (aiSourcesEl && Array.isArray(payload.used_attachment_ids)) {
                    aiSourcesEl.value = payload.used_attachment_ids.join(',');
                }

                if (statusBox) {
                    statusBox.textContent = '✓ ' + count + ' Prüffelder + Auflagen-Entwurf per KI vorbefüllt (' + (payload.summary || '') + '). Bitte fachlich prüfen und freigeben.';
                }
            })
            .catch(function () {
                btn.disabled = false;
                if (statusBox) statusBox.textContent = 'Fehler bei der KI-Gate-Vorbefüllung.';
            });
        });
    });
})();
</script>
