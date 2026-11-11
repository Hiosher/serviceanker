<?php
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementBlueprint $activeBlueprint
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var list<\App\Enums\ApplicationDeploymentModel> $deploymentModels
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Models\Role> $roles
 * @var bool $isIrmEnabled
 * @var bool $aiAvailable
 */
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
$selectedBoKey = $procurement->businessOwnerType . ':' . $procurement->businessOwnerValue;
$selectedFaKey = $procurement->functionalAdminType . ':' . $procurement->functionalAdminValue;
$selectedToKey = $procurement->technicalOwnerType . ':' . $procurement->technicalOwnerValue;
?>
<div class="mb-3 flex-between">
    <a href="/app-procurement/<?= $procurement->id ?>" class="btn btn-outline btn-sm">&larr; Zurück zum Vorgang (<?= e($procurement->requestNumber) ?>)</a>
</div>

<?php if ($procurement->replacesProcurementId !== null): ?>
    <div class="alert alert-info mb-4" style="border-left:4px solid #2563eb;">
        <div class="d-flex align-items-start gap-2">
            <span style="font-size:1.3rem;">ℹ️</span>
            <div class="flex-grow-1">
                <strong>Nachfolge-Entwurf:</strong> Dieser Entwurf basiert auf dem zuvor abgelehnten Beschaffungsantrag
                <a href="/app-procurement/<?= e((string) $procurement->replacesProcurementId) ?>" class="font-weight-bold" target="_blank">
                    <code><?= e($procurement->replacesRequestNumber ?? ('#' . $procurement->replacesProcurementId)) ?></code>
                    <?php if (!empty($predecessorProc)): ?>
                        (<?= e($predecessorProc->applicationName) ?>)
                    <?php endif; ?>
                </a>.
                <?php if (!empty($rejectionDetails)): ?>
                    <div class="mt-2 p-2 rounded" style="background:rgba(239, 68, 68, 0.08);border:1px solid rgba(239, 68, 68, 0.2);color:#991b1b;">
                        <div class="small font-weight-bold">
                            🛑 Ablehnungsgrund im Vorantrag (Gate „<?= e((string) ($rejectionDetails['gate_title'] ?? '')) ?>“):
                        </div>
                        <div class="small mt-1" style="white-space:pre-wrap;"><?= e((string) ($rejectionDetails['decision_comment'] ?? 'Keine Begründung angegeben')) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge badge-warning" style="font-size:0.8rem;">Entwurf</span>
                <h1 class="h3 mb-0">Entwurf bearbeiten &amp; vervollständigen: <?= e($procurement->requestNumber) ?></h1>
            </div>
            <p class="text-muted mb-0">
                Sie können alle Stammdaten, Verantwortlichkeiten sowie den gesamten Intake-Fragebogen anpassen und ergänzen, bevor Sie das Verfahren verbindlich starten.
            </p>
        </div>
    </div>
    <div class="card-body">
        <!-- Ausgewählter Blueprint Banner -->
        <div class="mb-4 p-3" style="background:#f0f9ff;border:1px solid #bae6fd;border-left:5px solid #0284c7;border-radius:6px;">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
                <div style="display:flex;align-items:center;gap:0.75rem;min-width:0;">
                    <div style="width:36px;height:36px;border-radius:6px;background:#e0f2fe;color:#0284c7;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <?= svg_icon($activeBlueprint->icon !== '' ? $activeBlueprint->icon : 'layers', ['style' => 'width:20px;height:20px;']) ?>
                    </div>
                    <h2 class="h5" style="margin:0;font-weight:600;color:#0369a1;line-height:1.2;"><?= e($activeBlueprint->name) ?></h2>
                </div>
                <div>
                    <span class="badge badge-info" style="font-size:0.75rem;white-space:nowrap;">Prozess-Blueprint</span>
                </div>
            </div>
            <?php if (!empty($activeBlueprint->description)): ?>
                <p class="text-muted small" style="margin:0.4rem 0 0 0;padding-left:48px;line-height:1.45;"><?= e($activeBlueprint->description) ?></p>
            <?php endif; ?>
        </div>

        <!-- Wizard Stepper Header -->
        <div class="mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2" id="wizard-steps-nav">
                <button type="button" class="btn btn-sm wizard-step-btn active" data-step="1" style="flex:1;text-align:center;border-bottom:3px solid var(--primary,#2563eb);background:none;border-top:none;border-left:none;border-right:none;font-weight:600;padding:0.6rem 0.3rem;">
                    1. Stammdaten
                </button>
                <button type="button" class="btn btn-sm wizard-step-btn text-muted" data-step="2" style="flex:1;text-align:center;border-bottom:3px solid #e2e8f0;background:none;border-top:none;border-left:none;border-right:none;padding:0.6rem 0.3rem;">
                    2. Rollen &amp; Budget
                </button>
                <button type="button" class="btn btn-sm wizard-step-btn text-muted" data-step="3" style="flex:1;text-align:center;border-bottom:3px solid #e2e8f0;background:none;border-top:none;border-left:none;border-right:none;padding:0.6rem 0.3rem;">
                    3. Fachfragebogen
                </button>
                <button type="button" class="btn btn-sm wizard-step-btn text-muted" data-step="4" style="flex:1;text-align:center;border-bottom:3px solid #e2e8f0;background:none;border-top:none;border-left:none;border-right:none;padding:0.6rem 0.3rem;">
                    4. Zusammenfassung &amp; Einreichen
                </button>
            </div>
        </div>

        <!-- Optionale KI-Vorbefüllung aus Herstellerunterlagen (Collapsible, Standard: eingeklappt) -->
        <div id="step-1-ai-box" class="card mb-4" style="border:1px solid #bfdbfe;background:#f8fafc;border-radius:8px;overflow:hidden;">
            <div class="card-header p-3 d-flex justify-content-between align-items-center" onclick="toggleAiIntakeBox()" style="background:#eff6ff;cursor:pointer;user-select:none;">
                <div class="d-flex align-items-center gap-2">
                    <span style="color:#2563eb;"><?= svg_icon('sparkles', ['style' => 'width:18px;height:18px;']) ?></span>
                    <strong style="color:#1e3a8a;font-size:0.95rem;">Optionale KI-Dokumentenanalyse (Herstellerunterlagen auswerten)</strong>
                    <span class="badge badge-secondary" style="font-size:0.7rem;">Optional</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge badge-info" style="font-size:0.7rem;">Human-in-the-Loop Entwurf</span>
                    <span id="ai-intake-toggle-indicator" class="text-primary small" style="font-weight:600;">Ausklappen ▼</span>
                </div>
            </div>
            <div id="ai-intake-collapse-body" style="display:none;padding:1.25rem;background:#fff;border-top:1px solid #bfdbfe;">
                <p class="small mb-3" style="color:#1e40af;">
                    Laden Sie ein Produktdatenblatt, Angebot oder Leistungsbeschreibung hoch, um fehlende Angaben und Fragebogen-Antworten automatisch ergänzen zu lassen.
                </p>
                <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;">
                    <input type="file" id="ai_intake_doc_input" class="form-control form-control-sm" style="max-width:340px;" accept=".pdf,.txt,.md,.docx,.html,.json,.csv">
                    <button type="button" id="btn_ai_prefill_intake" class="btn btn-secondary btn-sm">
                        ✨ Unterlage analysieren &amp; Formular ergänzen
                    </button>
                    <span id="ai_intake_status" class="small text-muted"></span>
                </div>
            </div>
        </div>

        <form method="post" action="/app-procurement/<?= $procurement->id ?>/edit" enctype="multipart/form-data" id="procurement-edit-form">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="blueprint_id" id="blueprint_id" value="<?= e((string) $activeBlueprint->id) ?>">

            <!-- Live-Dublettenwarnung -->
            <div id="duplicate-warning-box" class="alert alert-warning mb-3" style="display:none;"></div>

            <!-- SCHRITT 1: Stammdaten -->
            <div class="wizard-pane" id="wizard-pane-1">
                <h3 class="h5 mb-3">1. Anwendungs- &amp; Hersteller-Stammdaten</h3>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="application_name">Name der Anwendung / Lösung <span class="text-danger">*</span></label>
                        <input type="text" id="application_name" name="application_name" class="form-control" required
                               value="<?= e($procurement->applicationName) ?>"
                               placeholder="z. B. Miro Enterprise, Personio HR, GitLab Ultimate">
                        <small class="text-muted" id="quote_application_name"></small>
                    </div>
                    <div class="form-group">
                        <label for="vendor_name">Hersteller / Anbieter <span class="text-danger">*</span></label>
                        <input type="text" id="vendor_name" name="vendor_name" class="form-control" required
                               value="<?= e($procurement->vendorName) ?>"
                               placeholder="z. B. RealtimeBoard Inc., Personio GmbH, GitLab Inc.">
                        <small class="text-muted" id="quote_vendor_name"></small>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="title">Individuelle Vorhabensbezeichnung (optional)</label>
                        <input type="text" id="title" name="title" class="form-control"
                               value="<?= e($procurement->title) ?>"
                               placeholder="z. B. Einführung Miro für UX- und Produktteams">
                    </div>
                    <div class="form-group">
                        <label for="deployment_model">Bereitstellungs- / Betriebsmodell <span class="text-danger">*</span></label>
                        <select id="deployment_model" name="deployment_model" class="form-control" required>
                            <?php foreach ($deploymentModels as $dm): ?>
                                <option value="<?= e($dm->value) ?>" <?= ($procurement->deploymentModel === $dm) ? 'selected' : '' ?>>
                                    <?= e($dm->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" id="quote_deployment_model"></small>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="target_version">Ziel-Version / Edition (optional)</label>
                        <input type="text" id="target_version" name="target_version" class="form-control"
                               value="<?= e($procurement->targetVersion ?? '') ?>"
                               placeholder="z. B. Enterprise Cloud Edition / v2026">
                        <small class="text-muted" id="quote_target_version"></small>
                    </div>
                    <div class="form-group">
                        <label for="target_ci_type">CMDB-Zieltyp (Gerätetyp) <span class="text-danger">*</span></label>
                        <select id="target_ci_type" name="target_ci_type" class="form-control" required>
                            <?php
                            $currentCiType = $procurement->targetCiType ?? $activeBlueprint?->defaultCiType ?? 'software';
                            $ciCases = isset($ciTypes) && is_array($ciTypes) ? $ciTypes : \App\Enums\CiType::cases();
                            ?>
                            <?php foreach ($ciCases as $ct): ?>
                                <option value="<?= e($ct->value) ?>" <?= ($currentCiType === $ct->value) ? 'selected' : '' ?>>
                                    <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Gerätetyp für das neue Configuration Item (<code>CI#</code>) bei der 1-Klick Go-Live Transition.</small>
                    </div>
                </div>
            </div>

            <!-- SCHRITT 2: Rollen, Mengengerüst & Budget -->
            <div class="wizard-pane" id="wizard-pane-2" style="display:none;">
                <h3 class="h5 mb-3">2. Verantwortlichkeiten, Mengengerüst &amp; Budget (TCO)</h3>

                <?php
                $govSchema = $activeBlueprint !== null
                    ? $activeBlueprint->governanceFormSchema
                    : \App\Services\AppProcurementBlueprintService::getDefaultGovernanceFormSchema();
                ?>

                <?php foreach ($govSchema as $gf): ?>
                    <?php
                    if (isset($gf['is_active']) && $gf['is_active'] === false) {
                        continue;
                    }
                    $gKey   = (string) ($gf['key'] ?? '');
                    $gLabel = (string) ($gf['label'] ?? $gKey);
                    $gReq   = !empty($gf['required']);
                    $gHelp  = (string) ($gf['help_text'] ?? '');
                    $gPlace = (string) ($gf['placeholder'] ?? '');
                    $gType  = (string) ($gf['type'] ?? 'text');
                    $gSrc   = (string) ($gf['options_source'] ?? 'custom');
                    ?>

                    <?php if ($gKey === 'service_center_id'): ?>
                        <?php
                        $bpAllowedScIds = $activeBlueprint?->allowedServiceCenterIds ?? [];
                        $filteredServiceCenters = array_values(array_filter(
                            $serviceCenters ?? [],
                            fn($sc) => $bpAllowedScIds === [] || in_array((int)$sc->id, $bpAllowedScIds, true)
                        ));
                        if ($filteredServiceCenters === [] && !empty($serviceCenters)) {
                            $filteredServiceCenters = $serviceCenters;
                        }
                        $preselectedScId = (int) ($procurement->serviceCenterId ?? $activeBlueprint?->defaultServiceCenterId ?? ($filteredServiceCenters[0]->id ?? 1));
                        $isSingleSc = count($filteredServiceCenters) === 1;
                        ?>
                        <?php if ($isSingleSc): ?>
                            <?php $singleSc = $filteredServiceCenters[0]; ?>
                            <div class="form-group mb-3">
                                <label class="font-weight-bold"><?= e($gLabel) ?> <span class="text-danger">*</span></label>
                                <?php if ($gHelp !== ''): ?>
                                    <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                                <?php endif; ?>
                                <div class="input-group" style="max-width:540px;">
                                    <input type="text" class="form-control" value="<?= e($singleSc->name) ?><?= $singleSc->codePrefix !== '' ? ' (' . e($singleSc->codePrefix) . ')' : '' ?>" readonly style="background:var(--bg-subtle,#f8fafc);font-weight:600;">
                                    <input type="hidden" id="service_center_id" name="service_center_id" value="<?= e((string)$singleSc->id) ?>">
                                </div>
                                <small class="text-muted d-block mt-1">🔒 Durch Prozess-Blueprint fest vorgegebenes Service-Center.</small>
                            </div>
                        <?php else: ?>
                            <div class="form-group mb-3">
                                <label for="service_center_id" class="font-weight-bold"><?= e($gLabel) ?> <span class="text-danger">*</span></label>
                                <?php if ($gHelp !== ''): ?>
                                    <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                                <?php endif; ?>
                                <select id="service_center_id" name="service_center_id" class="form-control" required>
                                    <option value="">-- Bitte Service-Center wählen --</option>
                                    <?php foreach ($filteredServiceCenters as $sc): ?>
                                        <option value="<?= e((string) $sc->id) ?>" <?= ($preselectedScId === (int)$sc->id) ? 'selected' : '' ?>>
                                            <?= e($sc->name) ?><?= $sc->codePrefix !== '' ? ' (' . e($sc->codePrefix) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted d-block mt-1">Auswahl auf die für diesen Blueprint freigegebenen Service-Center beschränkt.</small>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($gKey === 'business_owner'): ?>
                        <div class="form-group mb-3">
                            <label for="business_owner" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?>
                                <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                            <?php endif; ?>
                            <select id="business_owner" name="business_owner" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                <option value="">-- Bitte Verantwortlichen auswählen <?= $gReq ? '(Pflichtfeld)' : '' ?> --</option>
                                <?php if (!empty($positions)): ?>
                                    <optgroup label="🏛️ Organisatorische Stellen (IRM – Vorrangig)">
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="position:<?= $pos->id ?>" <?= ($selectedBoKey === 'position:' . $pos->id) ? 'selected' : '' ?>>
                                                Stelle: <?= e($pos->name) ?> (<?= e($pos->code) ?><?= $pos->department ? ' – ' . e($pos->department) : '' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="👥 System-Rollen (Alternativ)">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="role:<?= e($role->slug) ?>" <?= ($selectedBoKey === 'role:' . $role->slug) ? 'selected' : '' ?>>
                                            Rolle: <?= e($role->name) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                    <?php elseif ($gKey === 'functional_admin'): ?>
                        <div class="form-group mb-3">
                            <label for="functional_admin" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?>
                                <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                            <?php endif; ?>
                            <select id="functional_admin" name="functional_admin" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                <option value="">-- Bitte Verantwortlichen auswählen <?= $gReq ? '(Pflichtfeld)' : '' ?> --</option>
                                <?php if (!empty($positions)): ?>
                                    <optgroup label="🏛️ Organisatorische Stellen (IRM – Vorrangig)">
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="position:<?= $pos->id ?>" <?= ($selectedFaKey === 'position:' . $pos->id) ? 'selected' : '' ?>>
                                                Stelle: <?= e($pos->name) ?> (<?= e($pos->code) ?><?= $pos->department ? ' – ' . e($pos->department) : '' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="👥 System-Rollen (Alternativ)">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="role:<?= e($role->slug) ?>" <?= ($selectedFaKey === 'role:' . $role->slug) ? 'selected' : '' ?>>
                                            Rolle: <?= e($role->name) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                    <?php elseif ($gKey === 'technical_owner'): ?>
                        <div class="form-group mb-3">
                            <label for="technical_owner" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?>
                                <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                            <?php endif; ?>
                            <select id="technical_owner" name="technical_owner" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                <option value="">-- Bitte Verantwortlichen auswählen <?= $gReq ? '(Pflichtfeld)' : '' ?> --</option>
                                <?php if (!empty($positions)): ?>
                                    <optgroup label="🏛️ Organisatorische Stellen (IRM – Vorrangig)">
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="position:<?= $pos->id ?>" <?= ($selectedToKey === 'position:' . $pos->id) ? 'selected' : '' ?>>
                                                Stelle: <?= e($pos->name) ?> (<?= e($pos->code) ?><?= $pos->department ? ' – ' . e($pos->department) : '' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="👥 System-Rollen (Alternativ)">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="role:<?= e($role->slug) ?>" <?= ($selectedToKey === 'role:' . $role->slug) ? 'selected' : '' ?>>
                                            Rolle: <?= e($role->name) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                    <?php elseif ($gKey === 'estimated_users_count'): ?>
                        <div class="form-group mb-3">
                            <label for="estimated_users_count" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><p class="text-muted small mb-1"><?= e($gHelp) ?></p><?php endif; ?>
                            <input type="number" min="1" id="estimated_users_count" name="estimated_users_count" class="form-control"
                                   value="<?= e((string) ($procurement->estimatedUsersCount ?? '')) ?>"
                                   placeholder="<?= e($gPlace ?: 'z. B. 50') ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_users_count"></small>
                        </div>

                    <?php elseif ($gKey === 'cost_center'): ?>
                        <div class="form-group mb-3">
                            <label for="cost_center" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><p class="text-muted small mb-1"><?= e($gHelp) ?></p><?php endif; ?>
                            <input type="text" id="cost_center" name="cost_center" class="form-control"
                                   value="<?= e($procurement->costCenter ?? '') ?>"
                                   placeholder="<?= e($gPlace ?: 'z. B. KST-4200 (Digitalisierung)') ?>" <?= $gReq ? 'required' : '' ?>>
                        </div>

                    <?php elseif ($gKey === 'estimated_one_time_cost'): ?>
                        <div class="form-group mb-3">
                            <label for="estimated_one_time_cost" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><p class="text-muted small mb-1"><?= e($gHelp) ?></p><?php endif; ?>
                            <input type="number" step="0.01" min="0" id="estimated_one_time_cost" name="estimated_one_time_cost" class="form-control"
                                   value="<?= $procurement->estimatedOneTimeCost !== null ? e(number_format($procurement->estimatedOneTimeCost, 2, '.', '')) : '' ?>"
                                   placeholder="<?= e($gPlace ?: '0.00') ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_one_time_cost"></small>
                        </div>

                    <?php elseif ($gKey === 'estimated_annual_cost'): ?>
                        <div class="form-group mb-3">
                            <label for="estimated_annual_cost" class="font-weight-bold"><?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><p class="text-muted small mb-1"><?= e($gHelp) ?></p><?php endif; ?>
                            <input type="number" step="0.01" min="0" id="estimated_annual_cost" name="estimated_annual_cost" class="form-control"
                                   value="<?= $procurement->estimatedAnnualCost !== null ? e(number_format($procurement->estimatedAnnualCost, 2, '.', '')) : '' ?>"
                                   placeholder="<?= e($gPlace ?: 'z. B. 9600.00') ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_annual_cost"></small>
                        </div>

                    <?php else: ?>
                        <!-- Benutzerdefiniertes Governance-/Budget-Feld -->
                        <?php $val = (string) ($procurement->intakeData[$gKey] ?? ''); ?>
                        <div class="form-group mb-3 intake-dynamic-group" data-field-key="<?= e($gKey) ?>">
                            <label for="intake_<?= e($gKey) ?>" class="font-weight-bold">
                                <?= e($gLabel) ?> <?= $gReq ? '<span class="text-danger">*</span>' : '' ?>
                            </label>
                            <?php if ($gHelp !== ''): ?>
                                <p class="text-muted small mb-1"><?= e($gHelp) ?></p>
                            <?php endif; ?>
                            <?php if ($gType === 'textarea'): ?>
                                <textarea id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" rows="3" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>><?= e($val) ?></textarea>
                            <?php elseif ($gType === 'number'): ?>
                                <input type="number" step="any" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php elseif ($gType === 'date'): ?>
                                <input type="date" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php elseif ($gType === 'select'): ?>
                                <select id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                    <option value="">-- Bitte wählen --</option>
                                    <?php if ($gSrc === 'irm_positions'): ?>
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="<?= e((string) $pos->id) ?>" <?= ($val === (string) $pos->id) ? 'selected' : '' ?>>
                                                <?= e($pos->name) ?><?= $pos->code ? ' (' . e($pos->code) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'roles'): ?>
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= e($role->slug) ?>" <?= ($val === $role->slug) ? 'selected' : '' ?>>
                                                <?= e($role->name) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'users'): ?>
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?= e((string) $u->id) ?>" <?= ($val === (string) $u->id) ? 'selected' : '' ?>>
                                                <?= e($u->fullName()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'service_centers'): ?>
                                        <?php foreach ($serviceCenters as $sc): ?>
                                            <option value="<?= e((string) $sc->id) ?>" <?= ($val === (string) $sc->id) ? 'selected' : '' ?>>
                                                <?= e($sc->name) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php elseif (isset($gf['options']) && is_array($gf['options'])): ?>
                                        <?php foreach ($gf['options'] as $opt): ?>
                                            <?php
                                            $oVal = is_array($opt) ? (string) ($opt['value'] ?? '') : (string) $opt;
                                            $oLab = is_array($opt) ? (string) ($opt['label'] ?? $oVal) : (string) $opt;
                                            ?>
                                            <option value="<?= e($oVal) ?>" <?= ($val === $oVal) ? 'selected' : '' ?>><?= e($oLab) ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <!-- SCHRITT 3: Fachlicher Fragebogen -->
            <div class="wizard-pane" id="wizard-pane-3" style="display:none;">
                <h3 class="h5 mb-3">3. Fachlicher &amp; regulatorischer Erstfragebogen (<?= e($activeBlueprint->name) ?>)</h3>
                <?php if ($activeBlueprint->intakeFormSchema !== []): ?>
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
                        $depOp    = (string) ($field['depends_on']['operator'] ?? 'equals');
                        $currentVal = $procurement->intakeData[$fKey] ?? '';
                        ?>
                        <div class="form-group intake-dynamic-group"
                             data-field-key="<?= e($fKey) ?>"
                             data-dep-field="<?= e($depField) ?>"
                             data-dep-value="<?= e($depValue) ?>"
                             data-dep-operator="<?= e($depOp) ?>">
                            <label for="intake_<?= e($fKey) ?>">
                                <?= e($fLabel) ?> <?= $fReq ? '*' : '' ?>
                            </label>
                            <?php if ($fType === 'textarea'): ?>
                                <textarea id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" rows="3" <?= $fReq ? 'required' : '' ?>><?= e((string) $currentVal) ?></textarea>
                            <?php elseif ($fType === 'select'): ?>
                                <?php
                                $optSource = (string) ($field['options_source'] ?? 'custom');
                                $dynamicOpts = [];
                                if ($optSource === 'irm_positions') {
                                    foreach ($positions as $pos) {
                                        $dynamicOpts[] = ['value' => (string) $pos->id, 'label' => $pos->name . ($pos->code ? ' (' . $pos->code . ')' : '')];
                                    }
                                } elseif ($optSource === 'roles') {
                                    foreach ($roles as $r) {
                                        $dynamicOpts[] = ['value' => $r->slug, 'label' => $r->name];
                                    }
                                } elseif ($optSource === 'users') {
                                    foreach ($users as $u) {
                                        $dynamicOpts[] = ['value' => (string) $u->id, 'label' => $u->fullName()];
                                    }
                                } else {
                                    $dynamicOpts = $fOpts;
                                }
                                ?>
                                <select id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                    <option value="">– Bitte wählen –</option>
                                    <?php foreach ($dynamicOpts as $optKey => $opt): ?>
                                        <?php
                                        if (is_array($opt)) {
                                            $optVal = (string) ($opt['value'] ?? $optKey);
                                            $optLbl = (string) ($opt['label'] ?? $optVal);
                                        } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                            $optVal = (string) $optKey;
                                            $optLbl = (string) $opt;
                                        } else {
                                            $optVal = (string) $opt;
                                            $optLbl = (string) $opt;
                                        }
                                        ?>
                                        <option value="<?= e($optVal) ?>" <?= ((string) $currentVal === $optVal) ? 'selected' : '' ?>>
                                            <?= e($optLbl) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif ($fType === 'date'): ?>
                                <input type="date"
                                       id="intake_<?= e($fKey) ?>"
                                       name="intake_<?= e($fKey) ?>"
                                       class="form-control"
                                       value="<?= e((string) $currentVal) ?>"
                                       <?= $fReq ? 'required' : '' ?>>
                            <?php else: ?>
                                <input type="<?= $fType === 'number' ? 'number' : 'text' ?>"
                                       id="intake_<?= e($fKey) ?>"
                                       name="intake_<?= e($fKey) ?>"
                                       class="form-control"
                                       value="<?= e((string) $currentVal) ?>"
                                       <?= $fReq ? 'required' : '' ?>>
                            <?php endif; ?>
                            <?php if ($fHelp !== ''): ?>
                                <small class="text-muted d-block"><?= e($fHelp) ?></small>
                            <?php endif; ?>
                            <small class="text-info d-block" id="quote_<?= e($fKey) ?>"></small>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted">Für diesen Blueprint sind keine gesonderten Fachfragen konfiguriert.</p>
                <?php endif; ?>
            </div>

            <!-- SCHRITT 4: Zusammenfassung & Unterlagen -->
            <div class="wizard-pane" id="wizard-pane-4" style="display:none;">
                <h3 class="h5 mb-3">4. Zusammenfassung &amp; Verbindliche Einreichung</h3>

                <div class="card mb-4" style="background:#f8fafc;border:1px solid #e2e8f0;">
                    <div class="card-body">
                        <h4 class="h6 font-weight-bold mb-2">Prüfung Ihrer aktualisierten Antragsangaben:</h4>
                        <div class="grid-two-col small" id="wizard-summary-content">
                            <!-- Wird dynamisch befüllt -->
                        </div>
                    </div>
                </div>

                <h4 class="h6 font-weight-bold mb-2">Weitere Herstellerunterlage anhängen (optional):</h4>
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
            </div>

            <!-- Wizard Navigation Buttons -->
            <div class="d-flex justify-content-between align-items-center mt-4 pt-3" style="border-top:1px solid var(--border-color,#e2e8f0);">
                <div>
                    <a href="/app-procurement/<?= $procurement->id ?>" class="btn btn-outline btn-sm">Abbrechen</a>
                    <button type="button" class="btn btn-outline btn-sm ml-2" id="btn-wizard-prev" style="display:none;">
                        &larr; Zurück
                    </button>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" name="action" value="draft" class="btn btn-outline btn-sm" id="btn-save-draft" formnovalidate>
                        💾 Entwurf aktualisieren
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-wizard-next">
                        Weiter &rarr;
                    </button>
                    <button type="submit" name="action" value="submit" class="btn btn-success btn-sm" id="btn-wizard-submit" style="display:none;">
                        🚀 Verbindlich einreichen &amp; Triage starten
                    </button>
                </div>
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
            var depVal   = grp.getAttribute('data-dep-value') || '';
            var depOp    = grp.getAttribute('data-dep-operator') || 'equals';
            if (!depField) return;

            var parentInput = document.getElementById('intake_' + depField) || document.getElementById(depField);
            if (!parentInput) return;

            var curVal = parentInput.value;
            if (parentInput.type === 'checkbox') {
                curVal = parentInput.checked ? '1' : '0';
            }
            var actual = curVal !== undefined && curVal !== null ? String(curVal) : '';
            var visible = true;
            if (depOp === 'equals' || depOp === 'eq') {
                visible = (actual.toLowerCase() === depVal.toLowerCase());
            } else if (depOp === 'not_equals' || depOp === 'neq') {
                visible = (actual.toLowerCase() !== depVal.toLowerCase());
            } else if (depOp === 'is_not_empty' || depOp === 'not_empty') {
                visible = (actual.trim() !== '');
            } else if (depOp === 'is_empty' || depOp === 'empty') {
                visible = (actual.trim() === '');
            } else if (depOp === 'in') {
                var listIn = depVal.indexOf('|') > -1 ? depVal.split('|') : depVal.split(',');
                visible = listIn.map(function (s) { return s.trim().toLowerCase(); }).indexOf(actual.toLowerCase()) > -1;
            } else if (depOp === 'not_in') {
                var listNotIn = depVal.indexOf('|') > -1 ? depVal.split('|') : depVal.split(',');
                visible = listNotIn.map(function (s) { return s.trim().toLowerCase(); }).indexOf(actual.toLowerCase()) === -1;
            } else if (depOp === 'greater_than' || depOp === 'gt') {
                visible = !isNaN(parseFloat(actual)) && !isNaN(parseFloat(depVal)) && parseFloat(actual) > parseFloat(depVal);
            } else if (depOp === 'greater_than_or_equal' || depOp === 'gte') {
                visible = !isNaN(parseFloat(actual)) && !isNaN(parseFloat(depVal)) && parseFloat(actual) >= parseFloat(depVal);
            } else if (depOp === 'less_than' || depOp === 'lt') {
                visible = !isNaN(parseFloat(actual)) && !isNaN(parseFloat(depVal)) && parseFloat(actual) < parseFloat(depVal);
            } else if (depOp === 'less_than_or_equal' || depOp === 'lte') {
                visible = !isNaN(parseFloat(actual)) && !isNaN(parseFloat(depVal)) && parseFloat(actual) <= parseFloat(depVal);
            }

            grp.style.display = visible ? '' : 'none';
            var inputEl = grp.querySelector('input, select, textarea');
            if (inputEl && !visible) {
                inputEl.removeAttribute('required');
            }
        });
    }

    document.querySelectorAll('.intake-dynamic-group input, .intake-dynamic-group select, .intake-dynamic-group textarea').forEach(function (el) {
        el.addEventListener('change', updateConditionalFields);
        el.addEventListener('input', updateConditionalFields);
    });
    updateConditionalFields();

    // Toggle KI-Assistent Accordion
    window.toggleAiIntakeBox = function () {
        var body = document.getElementById('ai-intake-collapse-body');
        var ind = document.getElementById('ai-intake-toggle-indicator');
        if (!body || !ind) return;
        var isHidden = body.style.display === 'none' || body.style.display === '';
        body.style.display = isHidden ? 'block' : 'none';
        ind.textContent = isHidden ? 'Einklappen ▲' : 'Ausklappen ▼';
    };

    // KI-Dokumentenvorbefüllung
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

    // Wizard Stepper Logik
    var currentStep = 1;
    var totalSteps = 4;
    var btnPrev = document.getElementById('btn-wizard-prev');
    var btnNext = document.getElementById('btn-wizard-next');
    var btnSubmit = document.getElementById('btn-wizard-submit');
    var btnDraft = document.getElementById('btn-save-draft');
    var aiBox = document.getElementById('step-1-ai-box');

    function renderSummary() {
        var summaryBox = document.getElementById('wizard-summary-content');
        if (!summaryBox) return;

        var appName = (document.getElementById('application_name') || {}).value || '–';
        var vendor = (document.getElementById('vendor_name') || {}).value || '–';
        var title = (document.getElementById('title') || {}).value || '–';
        var deploySelect = document.getElementById('deployment_model');
        var deployText = (deploySelect && deploySelect.selectedIndex >= 0) ? deploySelect.options[deploySelect.selectedIndex].text : '–';
        var scEl = document.getElementById('service_center_id');
        var scText = '–';
        if (scEl) {
            if (scEl.tagName === 'SELECT' && scEl.selectedIndex >= 0) {
                scText = scEl.options[scEl.selectedIndex].text;
            } else if (scEl.tagName === 'INPUT') {
                var prevInp = scEl.previousElementSibling;
                scText = (prevInp && prevInp.tagName === 'INPUT') ? prevInp.value : scEl.value;
            }
        }
        var ciSelect = document.getElementById('target_ci_type');
        var ciText = (ciSelect && ciSelect.selectedIndex >= 0) ? ciSelect.options[ciSelect.selectedIndex].text : '–';
        var boSelect = document.getElementById('business_owner');
        var boText = (boSelect && boSelect.selectedIndex >= 0) ? boSelect.options[boSelect.selectedIndex].text : '–';
        var faSelect = document.getElementById('functional_admin');
        var faText = (faSelect && faSelect.selectedIndex >= 0) ? faSelect.options[faSelect.selectedIndex].text : '–';
        var toSelect = document.getElementById('technical_owner');
        var toText = (toSelect && toSelect.selectedIndex >= 0) ? toSelect.options[toSelect.selectedIndex].text : '–';
        var usersCount = (document.getElementById('estimated_users_count') || {}).value || 'k. A.';
        var costCenter = (document.getElementById('cost_center') || {}).value || 'k. A.';
        var oneTime = (document.getElementById('estimated_one_time_cost') || {}).value || '0.00';
        var annual = (document.getElementById('estimated_annual_cost') || {}).value || '0.00';

        var html = '<div>' +
            '<div class="mb-1"><strong>Anwendung:</strong> ' + appName + '</div>' +
            '<div class="mb-1"><strong>Hersteller:</strong> ' + vendor + '</div>' +
            '<div class="mb-1"><strong>Vorhaben:</strong> ' + title + '</div>' +
            '<div class="mb-1"><strong>Betriebsmodell:</strong> ' + deployText + '</div>' +
            '<div class="mb-1"><strong>CMDB-Zieltyp:</strong> ' + ciText + '</div>' +
            '<div class="mb-1"><strong>Federf. Service-Center:</strong> ' + scText + '</div>' +
            '</div>' +
            '<div>' +
            '<div class="mb-1"><strong>Anwendungsverantwortung:</strong> ' + boText + '</div>' +
            '<div class="mb-1"><strong>Fachl. Administration:</strong> ' + faText + '</div>' +
            '<div class="mb-1"><strong>Techn. Administration:</strong> ' + toText + '</div>' +
            '<div class="mb-1"><strong>Nutzer / Kostenstelle:</strong> ' + usersCount + ' Nutzer &middot; ' + costCenter + '</div>' +
            '<div class="mb-1"><strong>Kosten:</strong> ' + oneTime + ' € einmalig &middot; ' + annual + ' € p. a.</div>' +
            '</div>';

        var intakeItems = [];
        document.querySelectorAll('.intake-dynamic-group').forEach(function (grp) {
            if (grp.offsetParent === null) return;
            var lbl = grp.querySelector('label');
            var input = grp.querySelector('input, select, textarea');
            if (lbl && input && input.value) {
                var lText = lbl.textContent.replace('*', '').trim();
                var vText = input.tagName.toLowerCase() === 'select' && input.selectedIndex >= 0
                    ? input.options[input.selectedIndex].text
                    : input.value;
                intakeItems.push('<div class="mb-1"><strong>' + lText + ':</strong> ' + vText + '</div>');
            }
        });
        if (intakeItems.length > 0) {
            html += '<div style="grid-column: 1 / -1; margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--border-color, #cbd5e1);">' +
                '<div class="font-weight-bold mb-2 text-primary">Erfasste Fach- &amp; Compliance-Angaben (Intake):</div>' +
                '<div class="grid-two-col">' + intakeItems.join('') + '</div>' +
                '</div>';
        }

        summaryBox.innerHTML = html;
    }

    function validateCurrentPane(step) {
        var pane = document.getElementById('wizard-pane-' + step);
        if (!pane) return true;
        var inputs = pane.querySelectorAll('input, select, textarea');
        for (var i = 0; i < inputs.length; i++) {
            var el = inputs[i];
            if (el.offsetParent === null) continue;
            if (!el.checkValidity()) {
                el.reportValidity();
                return false;
            }
        }
        return true;
    }

    function setStep(step) {
        currentStep = step;

        for (var i = 1; i <= totalSteps; i++) {
            var p = document.getElementById('wizard-pane-' + i);
            if (p) p.style.display = (i === currentStep) ? '' : 'none';
        }

        if (aiBox) {
            aiBox.style.display = (currentStep === 1) ? '' : 'none';
        }

        document.querySelectorAll('.wizard-step-btn').forEach(function (btn) {
            var s = parseInt(btn.getAttribute('data-step'), 10);
            if (s === currentStep) {
                btn.style.borderBottomColor = 'var(--primary, #2563eb)';
                btn.style.fontWeight = '600';
                btn.classList.remove('text-muted');
                btn.classList.add('active');
            } else {
                btn.style.borderBottomColor = s < currentStep ? '#10b981' : '#e2e8f0';
                btn.style.fontWeight = 'normal';
                btn.classList.remove('active');
                if (s < currentStep) {
                    btn.classList.remove('text-muted');
                } else {
                    btn.classList.add('text-muted');
                }
            }
        });

        if (btnPrev) btnPrev.style.display = (currentStep > 1) ? '' : 'none';
        if (btnNext) btnNext.style.display = (currentStep < totalSteps) ? '' : 'none';
        if (btnSubmit) btnSubmit.style.display = (currentStep === totalSteps) ? '' : 'none';

        if (currentStep === 4) {
            renderSummary();
        }
    }

    if (btnPrev) {
        btnPrev.addEventListener('click', function () {
            if (currentStep > 1) setStep(currentStep - 1);
        });
    }

    if (btnNext) {
        btnNext.addEventListener('click', function () {
            if (validateCurrentPane(currentStep)) {
                if (currentStep < totalSteps) setStep(currentStep + 1);
            }
        });
    }

    document.querySelectorAll('.wizard-step-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetStep = parseInt(btn.getAttribute('data-step'), 10);
            if (targetStep < currentStep || validateCurrentPane(currentStep)) {
                setStep(targetStep);
            }
        });
    });

    setStep(1);
})();
</script>
