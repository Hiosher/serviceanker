<?php
/**
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var \App\Models\AppProcurementBlueprint|null $activeBlueprint
 * @var list<\App\Enums\ApplicationDeploymentModel> $deploymentModels
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var bool $aiAvailable
 */
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
?>
<div class="mb-3 flex-between">
    <a href="/app-procurement" class="btn btn-outline btn-sm">&larr; Zurück zur Verfahrensübersicht</a>
</div>

<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h1 class="h3 mb-1">Neue Anwendungsbeschaffung &amp; Software-Onboarding starten</h1>
            <p class="text-muted mb-0">
                Erfassen Sie eine neue Software- oder SaaS-Lösung. Nach dem Einreichen werden automatisch die zuständigen Fachbereiche (Architektur, ISB, DSB, Betriebsrat, Einkauf) gemäß Prozess-Blueprint eingebunden.
            </p>
        </div>
    </div>
    <div class="card-body">
        <!-- Blueprint-Wechsel -->
        <?php if (count($blueprints) > 1): ?>
            <form method="get" action="/app-procurement/create" class="mb-4 p-3" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                <label for="select_bp" class="font-weight-bold">Gewählter Prozess-Blueprint:</label>
                <div class="d-flex gap-2 mt-1">
                    <select id="select_bp" name="blueprint_id" class="form-control" onchange="this.form.submit()">
                        <?php foreach ($blueprints as $bp): ?>
                            <option value="<?= e((string) $bp->id) ?>" <?= ($activeBlueprint?->id === $bp->id) ? 'selected' : '' ?>>
                                <?= e($bp->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        <?php endif; ?>

        <!-- Optionale KI-Vorbefüllung aus Herstellerunterlagen -->
        <div class="card mb-4" style="border:1px solid #93c5fd;background:#eff6ff;">
            <div class="card-body">
                <div class="flex-between mb-2">
                    <div>
                        <strong style="color:#1e3a8a;">✨ KI-Dokumenten-Assistent für Antragsteller (Herstellerunterlagen auswerten)</strong>
                        <p class="small mb-0" style="color:#1e40af;">
                            Laden Sie ein Produktdatenblatt, ein kaufmännisches Angebot oder eine Leistungsbeschreibung (PDF, TXT, DOCX, HTML) hoch. Die lokale KI extrahiert Anwendungsname, Hersteller, Betriebsmodell, Kosten und beantwortet vorab die Fachfragen inkl. Quellenzitat.
                        </p>
                    </div>
                    <span class="badge badge-info">Human-in-the-Loop Entwurf</span>
                </div>
                <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;margin-top:0.75rem;">
                    <input type="file" id="ai_intake_doc_input" class="form-control form-control-sm" style="max-width:340px;" accept=".pdf,.txt,.md,.docx,.html,.json,.csv">
                    <button type="button" id="btn_ai_prefill_intake" class="btn btn-secondary btn-sm">
                        ✨ Unterlage analysieren &amp; Formular vorbefüllen
                    </button>
                    <span id="ai_intake_status" class="small text-muted"></span>
                </div>
            </div>
        </div>

        <form method="post" action="/app-procurement" enctype="multipart/form-data" id="procurement-create-form">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="blueprint_id" id="blueprint_id" value="<?= e((string) ($activeBlueprint?->id ?? 1)) ?>">

            <!-- Live-Dublettenwarnung -->
            <div id="duplicate-warning-box" class="alert alert-warning mb-3" style="display:none;"></div>

            <h3 class="h5 mb-3">1. Anwendungs- &amp; Hersteller-Stammdaten</h3>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="application_name">Name der neuen Anwendung / Lösung *</label>
                    <input type="text" id="application_name" name="application_name" class="form-control" required
                           placeholder="z. B. Miro Enterprise, Personio HR, GitLab Ultimate">
                    <small class="text-muted" id="quote_application_name"></small>
                </div>
                <div class="form-group">
                    <label for="vendor_name">Hersteller / SaaS-Provider *</label>
                    <input type="text" id="vendor_name" name="vendor_name" class="form-control" required
                           placeholder="z. B. RealtimeBoard Inc., Atlassian Pty Ltd">
                    <small class="text-muted" id="quote_vendor_name"></small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="title">Kurztitel des Beschaffungsvorhabens *</label>
                    <input type="text" id="title" name="title" class="form-control" required
                           placeholder="z. B. Einführung digitales Whiteboard für Produktentwicklung">
                    <small class="text-muted" id="quote_title"></small>
                </div>
                <div class="form-group">
                    <label for="deployment_model">Geplantes Betriebsmodell *</label>
                    <select id="deployment_model" name="deployment_model" class="form-control" required>
                        <?php foreach ($deploymentModels as $dm): ?>
                            <option value="<?= e($dm->value) ?>"><?= e($dm->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" id="quote_deployment_model"></small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="target_version">Ziel-Version / Edition (optional)</label>
                    <input type="text" id="target_version" name="target_version" class="form-control"
                           placeholder="z. B. Enterprise Cloud Edition / v2026">
                    <small class="text-muted" id="quote_target_version"></small>
                </div>
                <div class="form-group">
                    <label for="service_center_id">Federführendes Service-Center</label>
                    <select id="service_center_id" name="service_center_id" class="form-control">
                        <option value="0">– Standard gemäß Blueprint –</option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e((string) $sc->id) ?>" <?= ($activeBlueprint?->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h3 class="h5 mt-4 mb-3">2. Verantwortlichkeiten, Mengengerüst &amp; Budget (TCO)</h3>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="business_owner_user_id">Fachlicher Anwendungsverantwortlicher (Business Owner)</label>
                    <select id="business_owner_user_id" name="business_owner_user_id" class="form-control">
                        <option value="0">– Noch offen / Antragsteller –</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= e((string) $u->id) ?>" <?= $u->id === $currentUserId ? 'selected' : '' ?>>
                                <?= e($u->fullName) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="technical_owner_user_id">Technischer Betreuer (Technical Owner / App-Admin)</label>
                    <select id="technical_owner_user_id" name="technical_owner_user_id" class="form-control">
                        <option value="0">– Im Rahmen der Architekturprüfung festlegen –</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= e((string) $u->id) ?>">
                                <?= e($u->fullName) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="estimated_users_count">Geschätzte Anzahl Nutzer / Lizenzen</label>
                    <input type="number" min="1" id="estimated_users_count" name="estimated_users_count" class="form-control" placeholder="z. B. 50">
                    <small class="text-muted" id="quote_estimated_users_count"></small>
                </div>
                <div class="form-group">
                    <label for="cost_center">Belastete Kostenstelle / Budgettopf</label>
                    <input type="text" id="cost_center" name="cost_center" class="form-control" placeholder="z. B. KST-4200 (Digitalisierung)">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="estimated_one_time_cost">Geschätzte Einmalkosten / Setup (&euro; netto)</label>
                    <input type="number" step="0.01" min="0" id="estimated_one_time_cost" name="estimated_one_time_cost" class="form-control" placeholder="0.00">
                    <small class="text-muted" id="quote_estimated_one_time_cost"></small>
                </div>
                <div class="form-group">
                    <label for="estimated_annual_cost">Geschätzte laufende Jahreskosten p. a. (&euro; netto)</label>
                    <input type="number" step="0.01" min="0" id="estimated_annual_cost" name="estimated_annual_cost" class="form-control" placeholder="z. B. 9600.00">
                    <small class="text-muted" id="quote_estimated_annual_cost"></small>
                </div>
            </div>

            <!-- Dynamische Intake-Felder aus dem Blueprint -->
            <?php if ($activeBlueprint !== null && $activeBlueprint->intakeFormSchema !== []): ?>
                <h3 class="h5 mt-4 mb-3">3. Fachlicher &amp; regulatorischer Erstfragebogen (<?= e($activeBlueprint->name) ?>)</h3>
                <?php foreach ($activeBlueprint->intakeFormSchema as $field): ?>
                    <?php
                    $fKey   = (string) ($field['key'] ?? '');
                    $fLabel = (string) ($field['label'] ?? $fKey);
                    $fType  = (string) ($field['type'] ?? 'text');
                    $fReq   = (bool) ($field['required'] ?? false);
                    $fHelp  = (string) ($field['help_text'] ?? '');
                    $fOpts  = is_array($field['options'] ?? null) ? $field['options'] : [];
                    $depField = (string) ($field['depends_on']['field'] ?? '');
                    $depValue = (string) ($field['depends_on']['value'] ?? '');
                    ?>
                    <div class="form-group intake-dynamic-group"
                         data-field-key="<?= e($fKey) ?>"
                         data-dep-field="<?= e($depField) ?>"
                         data-dep-value="<?= e($depValue) ?>">
                        <label for="intake_<?= e($fKey) ?>">
                            <?= e($fLabel) ?> <?= $fReq ? '*' : '' ?>
                        </label>
                        <?php if ($fType === 'textarea'): ?>
                            <textarea id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" rows="3" <?= $fReq ? 'required' : '' ?>></textarea>
                        <?php elseif ($fType === 'select'): ?>
                            <select id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                <option value="">– Bitte wählen –</option>
                                <?php foreach ($fOpts as $opt): ?>
                                    <option value="<?= e((string) ($opt['value'] ?? '')) ?>">
                                        <?= e((string) ($opt['label'] ?? $opt['value'] ?? '')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="<?= $fType === 'number' ? 'number' : 'text' ?>"
                                   id="intake_<?= e($fKey) ?>"
                                   name="intake_<?= e($fKey) ?>"
                                   class="form-control"
                                   <?= $fReq ? 'required' : '' ?>>
                        <?php endif; ?>
                        <?php if ($fHelp !== ''): ?>
                            <small class="text-muted d-block"><?= e($fHelp) ?></small>
                        <?php endif; ?>
                        <small class="text-info d-block" id="quote_<?= e($fKey) ?>"></small>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <h3 class="h5 mt-4 mb-3">4. Erste Herstellerunterlage direkt mit anhängen (optional)</h3>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="initial_document_category">Dokumentkategorie</label>
                    <select id="initial_document_category" name="initial_document_category" class="form-control">
                        <?php foreach ($documentCategories as $cat): ?>
                            <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?> – <?= e($cat->targetAudienceHint()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="initial_vendor_document">Datei (Produktblatt, Angebot, TOMs, AVV)</label>
                    <input type="file" id="initial_vendor_document" name="initial_vendor_document" class="form-control">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-4 pt-3" style="border-top:1px solid var(--border-color,#e2e8f0);">
                <a href="/app-procurement" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> Beschaffungsantrag einreichen &amp; Fachbereichs-Gates starten
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var appNameInput = document.getElementById('application_name');
    var dupBox = document.getElementById('duplicate-warning-box');
    var dupTimer = null;

    if (appNameInput && dupBox) {
        appNameInput.addEventListener('input', function () {
            clearTimeout(dupTimer);
            var q = appNameInput.value.trim();
            if (q.length < 3) {
                dupBox.style.display = 'none';
                return;
            }
            dupTimer = setTimeout(function () {
                fetch('/api/app-procurement/duplicate-check?q=' + encodeURIComponent(q))
                    .then(function (r) { return r.json(); })
                    .then(function (resp) {
                        var data = resp && resp.data ? resp.data : resp;
                        var cmdbMatches = (data && data.cmdb_matches) ? data.cmdb_matches : [];
                        var procMatches = (data && data.procurement_matches) ? data.procurement_matches : [];
                        if (!cmdbMatches.length && !procMatches.length) {
                            dupBox.style.display = 'none';
                            return;
                        }
                        var msgs = [];
                        cmdbMatches.forEach(function (m) {
                            msgs.push('CMDB-Bestand: <strong>' + (m.ci_number || m.code || '') + ' – ' + m.name + '</strong> (' + m.status + ')');
                        });
                        procMatches.forEach(function (p) {
                            msgs.push('Laufende/Frühere Beschaffung: <strong>' + p.request_number + ' – ' + p.application_name + '</strong> (' + p.status + ')');
                        });
                        dupBox.innerHTML = '<strong>⚠️ Hinweis zur Portfolio-Redundanzprüfung:</strong> Es wurden ähnliche Anwendungen gefunden:<br>' + msgs.join('<br>');
                        dupBox.style.display = 'block';
                    })
                    .catch(function () {});
            }, 350);
        });
    }

    // Bedingte Sichtbarkeit für depends_on Felder
    function updateConditionalFields() {
        document.querySelectorAll('.intake-dynamic-group').forEach(function (grp) {
            var depField = grp.getAttribute('data-dep-field');
            var depVal   = grp.getAttribute('data-dep-value');
            if (!depField) return;
            var sourceEl = document.getElementById(depField) || document.getElementById('intake_' + depField);
            if (!sourceEl) return;
            var visible = (sourceEl.value === depVal);
            grp.style.display = visible ? '' : 'none';
            var inputEl = grp.querySelector('input, select, textarea');
            if (inputEl && !visible) {
                inputEl.removeAttribute('required');
            }
        });
    }

    document.getElementById('procurement-create-form').addEventListener('change', updateConditionalFields);
    updateConditionalFields();

    // KI-Vorbefüllung für Erstantrag
    var btnAi = document.getElementById('btn_ai_prefill_intake');
    var fileAi = document.getElementById('ai_intake_doc_input');
    var statusAi = document.getElementById('ai_intake_status');

    if (btnAi && fileAi) {
        btnAi.addEventListener('click', function () {
            if (!fileAi.files || !fileAi.files[0]) {
                statusAi.textContent = 'Bitte wählen Sie zuerst eine Herstellerunterlage (PDF, TXT, DOCX) aus.';
                return;
            }
            statusAi.textContent = 'Analysiere Herstellerunterlage und extrahiere Felder...';
            btnAi.disabled = true;

            var fd = new FormData();
            fd.append('_csrf_token', '<?= e(\App\Core\Session::getCsrfToken()) ?>');
            fd.append('blueprint_id', document.getElementById('blueprint_id').value);
            fd.append('vendor_document', fileAi.files[0]);

            fetch('/api/app-procurement/ai/prefill-intake', {
                method: 'POST',
                body: fd
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                btnAi.disabled = false;
                if (!res.success) {
                    statusAi.textContent = 'Fehler: ' + (res.error || 'Analyse nicht möglich');
                    return;
                }
                var payload = res.data || {};
                var fields = payload.suggested_fields || {};
                var quotes = payload.field_sources || {};
                var filledCount = 0;

                Object.keys(fields).forEach(function (k) {
                    var val = fields[k];
                    if (val === null || val === '') return;
                    var target = document.getElementById(k) || document.getElementById('intake_' + k);
                    if (target) {
                        target.value = val;
                        target.style.borderColor = '#3b82f6';
                        filledCount++;
                    }
                    var qEl = document.getElementById('quote_' + k);
                    if (qEl && quotes[k]) {
                        qEl.textContent = '✨ KI-Entwurf – Quelle: ' + quotes[k];
                    }
                });

                updateConditionalFields();
                statusAi.textContent = '✓ ' + filledCount + ' Felder aus Unterlage vorbefüllt (' + (payload.model_used || 'KI') + '). Bitte prüfen Sie alle Angaben vor dem Absenden.';
            })
            .catch(function () {
                btnAi.disabled = false;
                statusAi.textContent = 'Verbindungsfehler bei der Dokumentenanalyse.';
            });
        });
    }
})();
</script>
