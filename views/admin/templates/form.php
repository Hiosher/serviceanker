<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ChangeDeploymentType;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;

/**
 * @var bool $isEdit
 * @var ServiceCatalogItem|null $item
 * @var TicketType $defaultType
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<CustomFieldType> $customFieldTypes
 * @var list<ChangeDeploymentType> $deploymentTypes
 * @var list<ServiceCenter> $serviceCenters
 */
$deploymentTypes = $deploymentTypes ?? [];
$serviceCenters = $serviceCenters ?? [];
$allPositions = $allPositions ?? [];
$allCustomGroups = $allCustomGroups ?? [];
$allLdapGroups = $allLdapGroups ?? [];
$allUsers = $allUsers ?? [];

$currentType = $item?->templateType ?? $defaultType;
$currentImpact = $item?->defaultImpact ?? Impact::LOW;
$currentUrgency = $item?->defaultUrgency ?? Urgency::MEDIUM;
$actionUrl = $isEdit ? "/admin/templates/{$item->id}" : '/admin/templates';
$initialSchemaJson = json_encode($item?->formSchema ?? [], JSON_UNESCAPED_UNICODE);
$initialSubtasksJson = json_encode($item?->subtaskTemplates ?? [], JSON_UNESCAPED_UNICODE);
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2><?= $isEdit ? 'Vorlage bearbeiten' : 'Neue Vorlage' ?></h2>
        </div>
        <a href="/admin/templates" class="btn btn-outline btn-sm">&larr; Zurück</a>
    </div>

    <form method="post" action="<?= e($actionUrl) ?>" id="template-form" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">
        <input type="hidden" name="workflow_definition_json" id="workflow_definition_json" value="<?= e(json_encode($item?->workflowDefinition ?? null, JSON_UNESCAPED_UNICODE)) ?>">
        <input type="hidden" name="subtask_templates_json" id="subtask_templates_json" value="<?= e($initialSubtasksJson) ?>">

        <!-- 1. Vorlagentyp-Auswahl -->
        <fieldset class="schema-fieldset">
            <legend>Typ *</legend>
            <div style="display:flex;gap:2rem;align-items:center;flex-wrap:wrap;">
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="template_type" value="service_request" id="type_request"
                           <?= $currentType === TicketType::SERVICE_REQUEST ? 'checked' : '' ?>
                           onchange="onTemplateTypeChanged()">
                    <span>Anfrage (Service Request)</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="template_type" value="incident" id="type_incident"
                           <?= $currentType === TicketType::INCIDENT ? 'checked' : '' ?>
                           onchange="onTemplateTypeChanged()">
                    <span>Störung (Incident)</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="template_type" value="change" id="type_change"
                           <?= $currentType === TicketType::CHANGE ? 'checked' : '' ?>
                           onchange="onTemplateTypeChanged()">
                    <span>Änderung (Change Request)</span>
                </label>
            </div>
        </fieldset>

        <!-- 2. Stammdaten -->
        <fieldset class="schema-fieldset">
            <legend>Stammdaten</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required minlength="3" maxlength="150"
                           value="<?= e($item?->name ?? '') ?>"
                           placeholder="z. B. VPN-Zugang oder Hardware-Bestellung"
                           oninput="onNameInput(this.value)">
                </div>

                <div class="form-group">
                    <label for="slug">Kürzel (Slug) *</label>
                    <input type="text" id="slug" name="slug" class="form-control" required maxlength="100"
                           value="<?= e($item?->slug ?? '') ?>"
                           placeholder="z.B. vpn-verbindungsabbruch"
                           pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                           title="Nur Kleinbuchstaben, Zahlen und Bindestriche erlaubt.">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="category">Kategorie *</label>
                    <?php if (!empty($structuredCategories)): ?>
                        <select id="category" name="category" class="form-control" required>
                            <option value="">– Kategorie auswählen –</option>
                            <?php 
                            $foundCurrent = false;
                            foreach ($structuredCategories as $scat): 
                                $isSelected = ($item?->category === $scat->name);
                                if ($isSelected) { $foundCurrent = true; }
                            ?>
                                <option value="<?= e($scat->name) ?>"
                                        data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                        data-centers="<?= e(implode(',', $scat->serviceCenterIds)) ?>"
                                        <?= $isSelected ? 'selected' : '' ?>>
                                    <?= e($scat->name) ?><?= $scat->isGlobal ? ' (Global)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if ($item && !empty($item->category) && !$foundCurrent): ?>
                                <option value="<?= e($item->category) ?>" selected data-global="1">
                                    <?= e($item->category) ?> (Bestand)
                                </option>
                            <?php endif; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" id="category" name="category" class="form-control" required maxlength="100"
                               value="<?= e($item?->category ?? '') ?>"
                               list="category-suggestions"
                               placeholder="z.B. Netzwerk &amp; VPN, Arbeitsplatz, Cloud...">
                        <datalist id="category-suggestions">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="sort_order">Reihenfolge</label>
                    <input type="number" id="sort_order" name="sort_order" class="form-control" min="0" max="99999"
                           value="<?= e($item?->sortOrder ?? 100) ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="description">Beschreibung *</label>
                <textarea id="description" name="description" rows="2" class="form-control" required
                          placeholder="Kurze Erläuterung..."><?= e($item?->description ?? '') ?></textarea>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="default_service_center_id">Standard-Service-Center (Zielzuordnung)</label>
                    <select id="default_service_center_id" name="default_service_center_id" class="form-control" onchange="filterCategoriesByServiceCenter()">
                        <option value="">– Kein spezielles Center (Fallback) –</option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e($sc->id) ?>" <?= ($item?->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="keywords">Suchbegriffe</label>
                    <input type="text" id="keywords" name="keywords" class="form-control" maxlength="500"
                           value="<?= e($item?->keywords ?? '') ?>"
                           placeholder="z. B. maus, tastatur, peripherie, display, vpn, homeoffice">
                </div>
            </div>

            <div style="display:flex;flex-direction:column;gap:0.75rem;margin-top:0.75rem;">
                <label style="display:inline-flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                    <input type="checkbox" name="is_public" value="1" <?= ($item?->isPublic ?? true) ? 'checked' : '' ?> style="margin-top:0.2rem;">
                    <span>
                        <strong>Im Self-Service-Portal anbieten</strong>
                        <small class="text-muted" style="display:block;font-size:0.8rem;">Ermöglicht Meldern (Endanwendern), diese Vorlage im Portal auszuwählen. Wenn deaktiviert, steht sie nur IT-Bearbeitern/Agenten zur Verfügung.</small>
                    </span>
                </label>

                <div id="section-approval" style="<?= $currentType === TicketType::INCIDENT ? 'display:none;' : '' ?>">
                    <label style="display:inline-flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" name="requires_approval" id="requires_approval" value="1" <?= ($item?->requiresApproval ?? false) ? 'checked' : '' ?> onchange="onRequiresApprovalChanged()" style="margin-top:0.2rem;">
                        <span>
                            <strong>Gesteuerten Workflow / Genehmigungsprozess aktivieren</strong>
                            <small class="text-muted" style="display:block;font-size:0.8rem;">Aktiviert den Workflow-Editor für mehrstufige Genehmigungen, Unteraufträge und automatisierte Aktionen. (Ohne eigene Schritte greift die Standard-Freigabe.)</small>
                        </span>
                    </label>
                </div>

                <label style="display:inline-flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                    <input type="checkbox" name="is_csat_enabled" value="1" <?= ($item?->isCsatEnabled ?? false) ? 'checked' : '' ?> style="margin-top:0.2rem;">
                    <span>
                        <strong>CSAT-Zufriedenheitsbefragung anfordern</strong>
                        <small class="text-muted" style="display:block;font-size:0.8rem;">Sendet nach Lösungsbestätigung dieses Tickets automatisch eine Zufriedenheitsumfrage an den Melder.</small>
                    </span>
                </label>

                <label style="display:inline-flex;align-items:flex-start;gap:0.5rem;cursor:pointer;">
                    <input type="hidden" name="is_sla_enabled_present" value="1">
                    <input type="checkbox" name="is_sla_enabled" value="1" <?= ($item?->isSlaEnabled ?? true) ? 'checked' : '' ?> style="margin-top:0.2rem;">
                    <span>
                        <strong>Fristen &amp; SLA-Überwachung aktivieren</strong>
                        <small class="text-muted" style="display:block;font-size:0.8rem;">Wenn deaktiviert, werden für Tickets dieser Vorlage keine Reaktions- und Lösungsfristen berechnet. Es erfolgen keine Eskalationen oder SLA-Warnungen.</small>
                    </span>
                </label>
            </div>
        </fieldset>

        <!-- 3. Standard-Texte -->
        <fieldset class="schema-fieldset" id="section-incident-texts">
            <legend>Standardtexte</legend>
            <div class="form-group">
                <label for="default_title_prefix">Standard-Betreff</label>
                <input type="text" id="default_title_prefix" name="default_title_prefix" class="form-control" maxlength="150"
                       value="<?= e($item?->defaultTitlePrefix ?? '') ?>"
                       placeholder="z.B. [Störung] VPN-Verbindungsabbruch: ">
            </div>

            <div class="form-group">
                <label for="default_description_template">Standard-Beschreibung / Checkliste</label>
                <textarea id="default_description_template" name="default_description_template" rows="5" class="form-control"
                          placeholder="Checkliste zur Fehleranalyse:&#10;- Welche Fehlermeldung erscheint?&#10;- Welches Gerät ist betroffen?&#10;- Wurde das System neugestartet?"><?= e($item?->defaultDescriptionTemplate ?? '') ?></textarea>
            </div>
        </fieldset>

        <!-- 3b. Change-spezifische Standardwerte (F-018) -->
        <fieldset class="schema-fieldset" id="section-change-defaults" style="<?= $currentType === TicketType::CHANGE ? '' : 'display:none;' ?>">
            <legend>Change-Spezifika &amp; Standard-Pläne</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="default_change_category">Standard-Change-Art</label>
                    <select id="default_change_category" name="default_change_category" class="form-control">
                        <option value="">– Frei wählbar –</option>
                        <?php foreach (ChangeCategory::cases() as $cc): ?>
                            <option value="<?= e($cc->value) ?>" <?= ($item?->defaultChangeCategory === $cc) ? 'selected' : '' ?>>
                                <?= e($cc->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="default_risk_level">Standard-Risikostufe</label>
                    <select id="default_risk_level" name="default_risk_level" class="form-control">
                        <option value="">– Frei wählbar –</option>
                        <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                            <option value="<?= e($rl->value) ?>" <?= ($item?->defaultRiskLevel === $rl) ? 'selected' : '' ?>>
                                <?= e($rl->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="default_target_type">Vorausgewählte Zielzuordnung (Entweder-Oder)</label>
                    <select id="default_target_type" name="default_target_type" class="form-control">
                        <option value="">– Standard (CMDB-Assets) –</option>
                        <?php foreach (ChangeTargetType::cases() as $tt): ?>
                            <option value="<?= e($tt->value) ?>" <?= ($item?->defaultTargetType === $tt) ? 'selected' : '' ?>>
                                <?= e($tt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="default_deployment_type_id">Standard-Ausbringungstyp (falls Ziel = Ausbringungstyp)</label>
                    <select id="default_deployment_type_id" name="default_deployment_type_id" class="form-control">
                        <option value="">– Keiner vorausgewählt –</option>
                        <?php foreach ($deploymentTypes as $dt): ?>
                            <option value="<?= e($dt->id) ?>" <?= ($item?->defaultDeploymentTypeId === $dt->id) ? 'selected' : '' ?>>
                                <?= e($dt->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="default_rollback_template">Standard-Rückfallplan (Rollback-Plan Vorlage)</label>
                <textarea id="default_rollback_template" name="default_rollback_template" rows="3" class="form-control"
                          placeholder="Vordefinierte Schritte zur Wiederherstellung des Ausgangszustands bei Fehlschlag..."><?= e($item?->defaultRollbackTemplate ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label for="default_test_plan_template">Standard-Test- &amp; Validierungsplan</label>
                <textarea id="default_test_plan_template" name="default_test_plan_template" rows="3" class="form-control"
                          placeholder="Vordefinierte Prüfschritte nach Durchführung der Änderung..."><?= e($item?->defaultTestPlanTemplate ?? '') ?></textarea>
            </div>
        </fieldset>

        <!-- 4. Priorität -->
        <fieldset class="schema-fieldset">
            <legend>Priorität</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="default_impact">Auswirkung *</label>
                    <select id="default_impact" name="default_impact" class="form-control" required onchange="updateCalculatedPriority()">
                        <?php foreach ($impacts as $impact): ?>
                            <option value="<?= e($impact->value) ?>" <?= $impact === $currentImpact ? 'selected' : '' ?>>
                                <?= e($impact->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="default_urgency">Dringlichkeit *</label>
                    <select id="default_urgency" name="default_urgency" class="form-control" required onchange="updateCalculatedPriority()">
                        <?php foreach ($urgencies as $urgency): ?>
                            <option value="<?= e($urgency->value) ?>" <?= $urgency === $currentUrgency ? 'selected' : '' ?>>
                                <?= e($urgency->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="background:var(--bg-subtle,#f8fafc);padding:0.75rem 1rem;border-radius:4px;border:1px solid var(--border-color,#e2e8f0);display:flex;align-items:center;gap:1rem;">
                <span style="font-size:0.9rem;font-weight:600;">Priorität:</span>
                <span id="priority-preview-badge" class="badge">Wird berechnet...</span>
            </div>
        </fieldset>

        <!-- 5. Zusatzfelder -->
        <fieldset class="schema-fieldset" id="section-form-builder">
            <div class="flex-between mb-sm">
                <legend style="margin-bottom:0;">Zusatzfelder</legend>
                <button type="button" class="btn btn-sm btn-outline" onclick="addFieldRow()">
                    Zusatzfeld hinzufügen
                </button>
            </div>

            <div id="fields-container" style="display:flex;flex-direction:column;gap:0.75rem;">
                <!-- Dynamische Feldzeilen werden per JS injiziert -->
            </div>

            <div id="no-fields-notice" style="text-align:center;padding:1.5rem;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:6px;display:none;">
                <span class="text-muted">Keine Zusatzfelder vorhanden.</span>
            </div>
        </fieldset>

        <!-- 6. Ablauf- & Genehmigungsworkflow (F-015 DAG Workflow Engine) -->
        <fieldset class="schema-fieldset" id="section-workflow-builder" style="<?= ($currentType === TicketType::INCIDENT || !($item?->requiresApproval ?? false)) ? 'display:none;' : '' ?>">
            <div class="flex-between mb-sm">
                <div>
                    <legend style="margin-bottom:0;">Ablauf- &amp; Genehmigungsworkflow</legend>
                    <small class="text-muted">Mehrstufige Genehmigungen, Unteraufträge (Child-Tickets), Teilaufgaben und automatisierte Aktionen (Webhooks) definieren.</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline" onclick="addWorkflowStepRow()">
                    + Schritt hinzufügen
                </button>
            </div>

            <div id="workflow-steps-container" style="display:flex;flex-direction:column;gap:0.75rem;">
                <!-- Dynamische Workflow-Schritte per JS -->
            </div>

            <div id="no-steps-notice" style="text-align:center;padding:1.5rem;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:6px;display:none;">
                <span class="text-muted">Keine Workflow-Schritte definiert. (Standard: Einfache Rollengenehmigung)</span>
            </div>
        </fieldset>

        <!-- 7. Automatische Teilaufgaben (Sub-Tasks) -->
        <fieldset class="schema-fieldset" id="section-subtasks-builder">
            <div class="flex-between mb-sm">
                <div>
                    <legend style="margin-bottom:0;">Automatische Teilaufgaben (Sub-Tasks)</legend>
                    <small class="text-muted">Vordefinierte Teilaufgaben, die bei Erstellung eines Tickets aus dieser Vorlage automatisch generiert werden.</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline" onclick="addSubtaskRow()">
                    + Teilaufgabe hinzufügen
                </button>
            </div>

            <div id="subtasks-container" style="display:flex;flex-direction:column;gap:0.75rem;">
                <!-- Dynamische Teilaufgaben per JS -->
            </div>

            <div id="no-subtasks-notice" style="text-align:center;padding:1.5rem;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:6px;display:none;">
                <span class="text-muted">Keine automatischen Teilaufgaben für diese Vorlage definiert.</span>
            </div>
        </fieldset>

        <!-- Speichern & Abbrechen -->
        <div class="filter-actions mt-lg" style="display:flex;gap:1rem;align-items:center;">
            <button type="submit" class="btn btn-primary">
                <?= $isEdit ? 'Speichern' : 'Vorlage anlegen' ?>
            </button>
            <a href="/admin/templates" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

<!-- Template für eine Subtask-Zeile -->
<template id="subtask-row-template">
    <div class="subtask-row card" style="padding:0.75rem 1rem;background:#fff;border:1px solid #cbd5e1;border-radius:6px;">
        <div style="display:flex;gap:1rem;align-items:flex-end;">
            <div class="form-group mb-0" style="flex:2;">
                <label style="font-size:0.8rem;font-weight:600;">Titel der Teilaufgabe *</label>
                <input type="text" class="form-control form-control-sm subtask-title" placeholder="z. B. AD-Konto einrichten oder Hardware bereitstellen" required>
            </div>
            <div class="form-group mb-0" style="flex:1;">
                <label style="font-size:0.8rem;font-weight:600;">Zuständige Gruppe / Rolle</label>
                <input type="text" class="form-control form-control-sm subtask-group" placeholder="z. B. 1st-Level Support, IT-Infrastruktur">
            </div>
            <button type="button" class="btn btn-sm btn-ghost text-danger delete-subtask-btn" title="Teilaufgabe entfernen" style="padding:4px 8px;margin-bottom:2px;">
                Entfernen
            </button>
        </div>
    </div>
</template>

<!-- Template für eine Feldzeile im Form-Builder -->
<template id="field-row-template">
    <div class="field-row card" style="padding:1rem;background:#fff;border:1px solid #cbd5e1;border-radius:6px;position:relative;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
            <span class="field-index-badge text-mono" style="font-size:0.8rem;background:#e2e8f0;padding:2px 8px;border-radius:4px;font-weight:600;">
                Feld #1
            </span>
            <button type="button" class="btn btn-sm btn-ghost text-danger delete-field-btn" title="Feld entfernen" style="padding:2px 6px;">
                Entfernen
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Bezeichnung *</label>
                <input type="text" class="form-control form-control-sm field-label" required
                       placeholder="z.B. Kostenstelle oder Modell-Auswahl">
            </div>

            <div class="form-group mb-sm">
                <label>Schlüssel (Key) *</label>
                <input type="text" class="form-control form-control-sm field-key" required
                       placeholder="z.B. cost_center oder laptop_model"
                       pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Typ *</label>
                <select class="form-control form-control-sm field-type" onchange="onFieldTypeChange(this)">
                    <?php foreach ($customFieldTypes as $cft): ?>
                        <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-sm">
                <label>Platzhalter</label>
                <input type="text" class="form-control form-control-sm field-placeholder"
                       placeholder="z.B. KST-1234">
            </div>
        </div>

        <div class="form-group mb-sm field-options-group" style="display:none;">
            <label>Optionen (kommagetrennt) *</label>
            <textarea class="form-control form-control-sm field-options" rows="2"
                      placeholder="Option 1, Option 2, Option 3"></textarea>
            <small class="text-muted">Mindestens zwei Optionen angeben.</small>
        </div>

        <!-- F-015: CMDB CI Filter Konfiguration -->
        <div class="field-cmdb-ci-group mt-sm" style="display:none;background:#eff6ff;padding:0.5rem;border-radius:4px;">
            <div class="form-group mb-0">
                <label style="font-size:0.8rem;">CMDB CI-Typ Einschränkung (optional)</label>
                <select class="form-control form-control-sm field-ci-type">
                    <option value="">Alle CI-Typen</option>
                    <option value="software">Software</option>
                    <option value="server">Server</option>
                    <option value="hardware">Hardware / Client</option>
                    <option value="network">Netzwerk</option>
                    <option value="database">Datenbank</option>
                    <option value="cloud_service">Cloud Service</option>
                    <option value="service">Service</option>
                    <option value="storage">Storage</option>
                    <option value="other">Sonstiges</option>
                </select>
            </div>
        </div>

        <!-- F-015: CMDB Attribut Auto-Fill Konfiguration -->
        <div class="field-cmdb-attr-group grid-two-col mt-sm" style="display:none;background:#eff6ff;padding:0.5rem;border-radius:4px;gap:0.5rem;">
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">Quell-CI-Feld (Name des CMDB-CI Felds) *</label>
                <input type="text" class="form-control form-control-sm field-source-ci" placeholder="z.B. target_ci">
            </div>
            <div class="form-group mb-0">
                <label style="font-size:0.78rem;">CI-Attribut (z.B. ip_address, location, owner_name) *</label>
                <input type="text" class="form-control form-control-sm field-ci-attribute" placeholder="z.B. ip_address oder owner_name">
            </div>
            <div class="form-group mb-0" style="grid-column:1 / -1;">
                <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.82rem;">
                    <input type="checkbox" class="field-read-only" value="1">
                    <span>Schreibgeschützt (vom Melder nicht veränderbar)</span>
                </label>
            </div>
        </div>

        <!-- F-015: Bedingte Sichtbarkeit (depends_on) -->
        <div style="border-top:1px dashed #e2e8f0;margin-top:0.75rem;padding-top:0.5rem;">
            <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;">
                <input type="checkbox" class="field-depends-enabled" value="1">
                <span>Bedingte Sichtbarkeit (Abhängigkeit von anderem Zusatzfeld)</span>
            </label>
            <div class="field-depends-group grid-two-col mt-xs" style="display:none;background:#f8fafc;padding:0.5rem;border-radius:4px;gap:0.5rem;">
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Abhängig von Zusatzfeld</label>
                    <select class="form-control form-control-sm field-depends-field">
                        <option value="">– Zusatzfeld auswählen –</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Operator</label>
                    <select class="form-control form-control-sm field-depends-operator">
                        <option value="equals">Gleich (=)</option>
                        <option value="not_equals">Ungleich (!=)</option>
                        <option value="is_not_empty">Nicht leer</option>
                        <option value="in">Enthalten in Liste</option>
                    </select>
                </div>
                <div class="form-group mb-0" style="grid-column:1 / -1;">
                    <label style="font-size:0.78rem;">Erwarteter Wert</label>
                    <input type="text" class="form-control form-control-sm field-depends-value" placeholder="z.B. laptop">
                </div>
            </div>
        </div>

        <div style="margin-top:0.5rem;">
            <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;">
                <input type="checkbox" class="field-required" value="1">
                <span>Pflichtfeld</span>
            </label>
        </div>
    </div>
</template>

<!-- Template für Workflow- & Genehmigungsschritte (F-015 DAG Workflow Engine) -->
<template id="workflow-step-template">
    <div class="step-row card" style="padding:1rem;background:#fff;border:1px solid #cbd5e1;border-radius:6px;position:relative;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
            <div style="display:flex;align-items:center;gap:0.5rem;">
                <span class="step-index-badge text-mono" style="font-size:0.8rem;background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:4px;font-weight:600;">
                    Schritt #1
                </span>
                <span class="step-type-badge badge badge-neutral" style="font-size:0.75rem;">Genehmigung</span>
            </div>
            <button type="button" class="btn btn-sm btn-ghost text-danger delete-step-btn" title="Schritt entfernen" style="padding:2px 6px;">
                Entfernen
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Bezeichnung *</label>
                <input type="text" class="form-control form-control-sm step-name" required placeholder="z.B. Fachbereichsgenehmigung oder Hardware-Bereitstellung">
            </div>
            <div class="form-group mb-sm">
                <label>Schlüssel (Key) *</label>
                <input type="text" class="form-control form-control-sm step-key" required placeholder="z.B. manager_approval" pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Typ *</label>
                <select class="form-control form-control-sm step-type">
                    <option value="approval">Genehmigung (Approval)</option>
                    <option value="sub_request">Unterauftrag (Child-Ticket)</option>
                    <option value="subtask">Teilaufgabe (Checkliste)</option>
                    <option value="webhook">Automatisierte Aktion (Webhook)</option>
                </select>
            </div>
            <div class="form-group mb-sm" style="display:flex;align-items:flex-end;padding-bottom:0.35rem;">
                <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;margin-bottom:0;">
                    <input type="checkbox" class="step-visible-requester" value="1" checked>
                    <span>Für Ticket-Ersteller (Melder) sichtbar (Transparenz)</span>
                </label>
            </div>
        </div>

        <!-- 1. Konfiguration für Genehmigungen (approval) -->
        <div class="step-type-config-approval">
            <div class="grid-two-col">
                <div class="form-group mb-sm">
                    <label>Genehmiger-Quelle *</label>
                    <select class="form-control form-control-sm step-approver-source">
                        <option value="role">Rolle (RBAC)</option>
                        <option value="ci_owner">CI-Dataowner aus CMDB</option>
                        <option value="user">Fester Benutzer (Person)</option>
                        <option value="irm_position">IRM-Stelle (Organisatorische Stelle)</option>
                        <option value="custom_group">Berechtigungsgruppe (ServiceAnker)</option>
                        <option value="ldap_group">LDAP-Gruppe</option>
                    </select>
                </div>
                <div class="step-role-config form-group mb-sm">
                    <label>Rollen-Kürzel (Slug) *</label>
                    <input type="text" class="form-control form-control-sm step-role-slug" placeholder="z.B. teamlead, approver, admin" value="approver">
                </div>
                <div class="step-ci-config form-group mb-sm" style="display:none;">
                    <label>Quell-CI-Feldname (Formularfeld) *</label>
                    <input type="text" class="form-control form-control-sm step-source-ci-field" placeholder="z.B. target_ci">
                </div>
                <div class="step-user-config form-group mb-sm" style="display:none;">
                    <label>Benutzer auswählen *</label>
                    <select class="form-control form-control-sm step-user-id">
                        <option value="">– Benutzer wählen –</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= e($u->id) ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>, <?= e($u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-deputy-config form-group mb-sm" style="display:none;">
                    <label>Stellvertreter für diesen Schritt (optional)</label>
                    <select class="form-control form-control-sm step-deputy-user-id">
                        <option value="">– Kein fester Schritt-Stellvertreter (nur Profil-Stellvertreter) –</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= e($u->id) ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>, <?= e($u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-position-config form-group mb-sm" style="display:none;">
                    <label>IRM-Stelle *</label>
                    <select class="form-control form-control-sm step-position-id">
                        <option value="">– Stelle wählen –</option>
                        <?php foreach ($allPositions as $pos): ?>
                            <option value="<?= e($pos->id) ?>"><?= e($pos->name) ?> (<?= e($pos->code) ?><?= $pos->department ? ', ' . e($pos->department) : '' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-custom-group-config form-group mb-sm" style="display:none;">
                    <label>Berechtigungsgruppe (ServiceAnker) *</label>
                    <select class="form-control form-control-sm step-custom-group-id">
                        <option value="">– Berechtigungsgruppe wählen –</option>
                        <?php foreach ($allCustomGroups as $cg): ?>
                            <option value="<?= e($cg->id) ?>"><?= e($cg->name) ?> (<?= e($cg->memberCount) ?> Mitglieder)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-ldap-group-config form-group mb-sm" style="display:none;">
                    <label>LDAP-Gruppenname *</label>
                    <input type="text" list="ldap-groups-datalist" class="form-control form-control-sm step-ldap-group-name" placeholder="z.B. SG_ITSM_Approvers">
                    <datalist id="ldap-groups-datalist">
                        <?php foreach ($allLdapGroups as $lg): ?>
                            <option value="<?= e($lg->groupName) ?>"><?= e($lg->groupDn) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>

            <div class="mb-sm">
                <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;">
                    <input type="checkbox" class="step-auto-approve" value="1">
                    <span>Automatisch genehmigen, wenn Antragsteller selbst Genehmiger/Dataowner/Stelleninhaber ist</span>
                </label>
            </div>
        </div>

        <!-- 2. Konfiguration für Unteraufträge (sub_request) -->
        <div class="step-type-config-subrequest" style="display:none;">
            <div class="grid-two-col">
                <div class="form-group mb-sm">
                    <label>Katalog-Vorlage für Unterauftrag *</label>
                    <select class="form-control form-control-sm step-subrequest-template">
                        <option value="">– Vorlage wählen –</option>
                        <?php if (!empty($allTemplates)): ?>
                            <?php foreach ($allTemplates as $tpl): ?>
                                <option value="<?= e($tpl->id) ?>"><?= e($tpl->name) ?> (<?= e($tpl->templateType->label()) ?>)</option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-sm">
                    <label>Titel-Muster (optional)</label>
                    <input type="text" class="form-control form-control-sm step-subrequest-title" placeholder="z.B. Hardwarebeschaffung für neuen Mitarbeiter">
                </div>
            </div>
        </div>

        <!-- 3. Konfiguration für Checklisten-Teilaufgaben (subtask) -->
        <div class="step-type-config-subtask" style="display:none;">
            <div class="grid-two-col">
                <div class="form-group mb-sm">
                    <label>Titel der Teilaufgabe *</label>
                    <input type="text" class="form-control form-control-sm step-subtask-title" placeholder="z.B. Gerät im Lager kommissionieren">
                </div>
                <div class="form-group mb-sm">
                    <label>Zuständiges Team (Gruppe) *</label>
                    <input type="text" class="form-control form-control-sm step-subtask-group" placeholder="z.B. Desktop Support, Netzwerk">
                </div>
            </div>
        </div>

        <!-- 4. Konfiguration für Webhooks (webhook) -->
        <div class="step-type-config-webhook" style="display:none;">
            <div class="grid-two-col">
                <div class="form-group mb-sm">
                    <label>Event-Name / Aktion *</label>
                    <input type="text" class="form-control form-control-sm step-webhook-event" placeholder="z.B. workflow.provision_user">
                </div>
            </div>
        </div>

        <!-- Abhängigkeiten (DAG Fork-Join) -->
        <div class="step-depends-box mb-sm" style="background:#f8fafc;padding:0.6rem 0.75rem;border-radius:4px;border:1px solid #e2e8f0;">
            <div style="font-size:0.8rem;font-weight:600;margin-bottom:0.35rem;">
                Voraussetzungen (Startet erst, wenn alle markierten Schritte abgeschlossen sind):
            </div>
            <div class="step-depends-list" style="display:flex;flex-wrap:wrap;gap:0.75rem;font-size:0.8rem;"></div>
            <div class="step-depends-empty text-muted" style="font-size:0.75rem;">
                Keine vorherigen Schritte vorhanden (Startschritt – startet sofort).
            </div>
        </div>

        <!-- Bedingte Schrittausführung -->
        <div style="border-top:1px dashed #e2e8f0;padding-top:0.5rem;">
            <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;">
                <input type="checkbox" class="step-cond-enabled" value="1">
                <span>Bedingte Ausführung (Abhängigkeit von Zusatzfeld)</span>
            </label>
            <div class="step-cond-group grid-two-col mt-xs" style="display:none;background:#f8fafc;padding:0.5rem;border-radius:4px;gap:0.5rem;">
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Abhängig von Zusatzfeld</label>
                    <select class="form-control form-control-sm step-cond-field">
                        <option value="">– Zusatzfeld auswählen –</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label style="font-size:0.78rem;">Operator</label>
                    <select class="form-control form-control-sm step-cond-operator">
                        <option value="equals">Gleich (=)</option>
                        <option value="not_equals">Ungleich (!=)</option>
                        <option value="is_not_empty">Nicht leer</option>
                        <option value="in">Enthalten in Liste</option>
                    </select>
                </div>
                <div class="form-group mb-0" style="grid-column:1 / -1;">
                    <label style="font-size:0.78rem;">Erwarteter Wert</label>
                    <input type="text" class="form-control form-control-sm step-cond-value" placeholder="z.B. enterprise">
                </div>
            </div>
        </div>
    </div>
</template>

<script>
// 1. Prioritäts-Matrix
const priorityMatrix = {
    'critical': { 'critical': 'P1 (Kritisch)', 'high': 'P1 (Kritisch)', 'medium': 'P2 (Hoch)',     'low': 'P3 (Mittel)' },
    'high':     { 'critical': 'P1 (Kritisch)', 'high': 'P2 (Hoch)',     'medium': 'P3 (Mittel)',   'low': 'P3 (Mittel)' },
    'medium':   { 'critical': 'P2 (Hoch)',     'high': 'P3 (Mittel)',   'medium': 'P3 (Mittel)',   'low': 'P4 (Niedrig)' },
    'low':      { 'critical': 'P3 (Mittel)',   'high': 'P3 (Mittel)',   'medium': 'P4 (Niedrig)',  'low': 'P4 (Niedrig)' }
};

const priorityClasses = {
    'critical': { 'critical': 'badge-priority-p1', 'high': 'badge-priority-p1', 'medium': 'badge-priority-p2', 'low': 'badge-priority-p3' },
    'high':     { 'critical': 'badge-priority-p1', 'high': 'badge-priority-p2', 'medium': 'badge-priority-p3', 'low': 'badge-priority-p3' },
    'medium':   { 'critical': 'badge-priority-p2', 'high': 'badge-priority-p3', 'medium': 'badge-priority-p3', 'low': 'badge-priority-p4' },
    'low':      { 'critical': 'badge-priority-p3', 'high': 'badge-priority-p3', 'medium': 'badge-priority-p4', 'low': 'badge-priority-p4' }
};

function updateCalculatedPriority() {
    const impact = document.getElementById('default_impact').value;
    const urgency = document.getElementById('default_urgency').value;
    const badge = document.getElementById('priority-preview-badge');

    if (priorityMatrix[impact] && priorityMatrix[impact][urgency]) {
        badge.textContent = priorityMatrix[impact][urgency];
        badge.className = 'badge ' + priorityClasses[impact][urgency];
    }
}

// 2. Automatischer Slug aus Name bei Neuanlage
let isAutoSlug = <?= $isEdit ? 'false' : 'true' ?>;
function onNameInput(val) {
    if (!isAutoSlug) return;
    const slug = val.toLowerCase()
        .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    document.getElementById('slug').value = slug;
}
document.getElementById('slug').addEventListener('input', function() {
    isAutoSlug = false;
});

// 3. Vorlagentyp-Umschaltung
function onTemplateTypeChanged() {
    const isIncident = document.getElementById('type_incident').checked;
    const isChange = document.getElementById('type_change') && document.getElementById('type_change').checked;
    const approvalSec = document.getElementById('section-approval');
    const changeDefaultsSec = document.getElementById('section-change-defaults');
    const workflowSec = document.getElementById('section-workflow-builder');
    const reqAppr = document.getElementById('requires_approval');

    if (changeDefaultsSec) {
        changeDefaultsSec.style.display = isChange ? 'block' : 'none';
    }

    if (isIncident) {
        approvalSec.style.display = 'none';
        if (workflowSec) workflowSec.style.display = 'none';
        const titlePrefix = document.getElementById('default_title_prefix');
        if (!titlePrefix.value) {
            titlePrefix.placeholder = '[Störung] Betreff der Störung: ';
        }
    } else {
        approvalSec.style.display = 'block';
        if (workflowSec) {
            workflowSec.style.display = (reqAppr && reqAppr.checked) ? 'block' : 'none';
        }
    }
}

function onRequiresApprovalChanged() {
    const isIncident = document.getElementById('type_incident').checked;
    const reqAppr = document.getElementById('requires_approval');
    const workflowSec = document.getElementById('section-workflow-builder');
    if (workflowSec) {
        workflowSec.style.display = (!isIncident && reqAppr && reqAppr.checked) ? 'block' : 'none';
    }
}

// 4. Visueller Formular-Builder (F-001 & F-015)
let fields = [];
try {
    fields = JSON.parse(document.getElementById('form_schema_json').value) || [];
} catch(e) {
    fields = [];
}

const container = document.getElementById('fields-container');
const template = document.getElementById('field-row-template');
const notice = document.getElementById('no-fields-notice');

function populateCustomFieldSelect(selectElem, excludeKey, selectedValue) {
    if (!selectElem) return;
    const currentVal = selectedValue !== undefined && selectedValue !== null ? String(selectedValue) : String(selectElem.value || '');
    selectElem.innerHTML = '';

    const defaultOpt = document.createElement('option');
    defaultOpt.value = '';
    defaultOpt.textContent = fields.length === 0 ? '– Keine Zusatzfelder vorhanden –' : '– Zusatzfeld auswählen –';
    selectElem.appendChild(defaultOpt);

    let foundSelected = false;
    fields.forEach(f => {
        const key = f.key || f.name;
        if (!key) return;
        if (excludeKey && (key === excludeKey || f.key === excludeKey || f.name === excludeKey)) {
            return;
        }
        const opt = document.createElement('option');
        opt.value = key;
        opt.textContent = `${f.label || key} (${key})`;
        if (key === currentVal) {
            opt.selected = true;
            foundSelected = true;
        }
        selectElem.appendChild(opt);
    });

    if (currentVal && currentVal !== '' && !foundSelected) {
        const customOpt = document.createElement('option');
        customOpt.value = currentVal;
        customOpt.textContent = `${currentVal} (benutzerdefiniert)`;
        customOpt.selected = true;
        selectElem.appendChild(customOpt);
    }
}

function updateAllDependencyDropdowns() {
    // 1. Zusatzfelder-Abhängigkeiten aktualisieren
    if (container) {
        const fieldRows = container.querySelectorAll('.field-row');
        fieldRows.forEach((r, idx) => {
            const field = fields[idx];
            if (!field) return;
            const sel = r.querySelector('.field-depends-field');
            if (sel) {
                const currentSelected = (field.depends_on && field.depends_on.field !== undefined) ? field.depends_on.field : sel.value;
                populateCustomFieldSelect(sel, field.key || field.name, currentSelected);
            }
        });
    }

    // 2. Workflowschritte-Bedingungen aktualisieren
    if (wfContainer) {
        const stepRows = wfContainer.querySelectorAll('.step-row');
        stepRows.forEach((r, idx) => {
            const step = workflowSteps[idx];
            if (!step) return;
            const sel = r.querySelector('.step-cond-field');
            if (sel) {
                const currentSelected = (step.condition && step.condition.field !== undefined) ? step.condition.field : sel.value;
                populateCustomFieldSelect(sel, null, currentSelected);
            }
        });
    }
}

function renderFields() {
    container.innerHTML = '';
    if (fields.length === 0) {
        notice.style.display = 'block';
        return;
    }
    notice.style.display = 'none';

    fields.forEach((field, index) => {
        const clone = template.content.cloneNode(true);
        const row = clone.querySelector('.field-row');

        row.querySelector('.field-index-badge').textContent = `Zusatzfeld #${index + 1}`;
        row.querySelector('.field-key').value = field.key || field.name || '';
        row.querySelector('.field-label').value = field.label || '';
        row.querySelector('.field-type').value = field.type || 'text';
        row.querySelector('.field-placeholder').value = field.placeholder || '';
        row.querySelector('.field-required').checked = !!field.required;

        const optionsGroup = row.querySelector('.field-options-group');
        const optionsInput = row.querySelector('.field-options');
        const cmdbCiGroup = row.querySelector('.field-cmdb-ci-group');
        const ciTypeSelect = row.querySelector('.field-ci-type');
        const cmdbAttrGroup = row.querySelector('.field-cmdb-attr-group');
        const sourceCiInput = row.querySelector('.field-source-ci');
        const ciAttrInput = row.querySelector('.field-ci-attribute');
        const readOnlyCheck = row.querySelector('.field-read-only');

        function updateTypeGroups(type) {
            optionsGroup.style.display = type === 'select' ? 'block' : 'none';
            cmdbCiGroup.style.display = type === 'cmdb_ci' ? 'block' : 'none';
            cmdbAttrGroup.style.display = type === 'cmdb_attribute' ? 'grid' : 'none';
        }
        updateTypeGroups(field.type);

        if (field.type === 'select') {
            optionsInput.value = Array.isArray(field.options) ? field.options.join(', ') : (field.options || '');
        }
        if (field.ci_type) {
            ciTypeSelect.value = field.ci_type;
        }
        if (field.source_field) {
            sourceCiInput.value = field.source_field;
        }
        if (field.ci_attribute) {
            ciAttrInput.value = field.ci_attribute;
        }
        readOnlyCheck.checked = !!field.read_only;

        // Depends on
        const dependsCheck = row.querySelector('.field-depends-enabled');
        const dependsGroup = row.querySelector('.field-depends-group');
        const dependsFieldSelect = row.querySelector('.field-depends-field');
        const dependsOpSelect = row.querySelector('.field-depends-operator');
        const dependsValInput = row.querySelector('.field-depends-value');

        const savedDependsField = (field.depends_on && typeof field.depends_on === 'object') ? (field.depends_on.field || '') : '';
        populateCustomFieldSelect(dependsFieldSelect, field.key || field.name, savedDependsField);

        if (field.depends_on && typeof field.depends_on === 'object') {
            dependsCheck.checked = true;
            dependsGroup.style.display = 'grid';
            dependsFieldSelect.value = savedDependsField;
            dependsOpSelect.value = field.depends_on.operator || 'equals';
            dependsValInput.value = field.depends_on.value !== undefined ? (Array.isArray(field.depends_on.value) ? field.depends_on.value.join(', ') : field.depends_on.value) : '';
        }

        function updateFieldDepends() {
            if (dependsCheck.checked) {
                dependsGroup.style.display = 'grid';
                field.depends_on = {
                    field: dependsFieldSelect.value.trim(),
                    operator: dependsOpSelect.value,
                    value: dependsValInput.value
                };
            } else {
                dependsGroup.style.display = 'none';
                field.depends_on = null;
            }
        }

        dependsCheck.addEventListener('change', updateFieldDepends);
        dependsFieldSelect.addEventListener('change', updateFieldDepends);
        dependsOpSelect.addEventListener('change', updateFieldDepends);
        dependsValInput.addEventListener('input', updateFieldDepends);

        // Event-Bindings
        row.querySelector('.field-label').addEventListener('input', (e) => {
            field.label = e.target.value;
            const keyInput = row.querySelector('.field-key');
            if (!field._customKey && (field.key === '' || field.key.startsWith('field_'))) {
                const slug = e.target.value.toLowerCase()
                    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
                    .replace(/[^a-z0-9_]+/g, '_')
                    .replace(/^_+|_+$/g, '');
                if (slug) {
                    field.key = slug;
                    field.name = slug;
                    keyInput.value = slug;
                }
            }
            updateAllDependencyDropdowns();
        });
        row.querySelector('.field-key').addEventListener('input', (e) => {
            field._customKey = true;
            field.key = e.target.value;
            field.name = e.target.value;
            updateAllDependencyDropdowns();
        });
        row.querySelector('.field-type').addEventListener('change', (e) => {
            field.type = e.target.value;
            updateTypeGroups(e.target.value);
        });
        row.querySelector('.field-placeholder').addEventListener('input', (e) => {
            field.placeholder = e.target.value;
        });
        row.querySelector('.field-required').addEventListener('change', (e) => {
            field.required = e.target.checked;
        });
        optionsInput.addEventListener('input', (e) => {
            field.options = e.target.value.split(/[\r\n,]+/).map(s => s.trim()).filter(s => s.length > 0);
        });
        ciTypeSelect.addEventListener('change', (e) => {
            field.ci_type = e.target.value || null;
        });
        sourceCiInput.addEventListener('input', (e) => {
            field.source_field = e.target.value.trim();
        });
        ciAttrInput.addEventListener('input', (e) => {
            field.ci_attribute = e.target.value.trim();
        });
        readOnlyCheck.addEventListener('change', (e) => {
            field.read_only = e.target.checked;
        });

        row.querySelector('.delete-field-btn').addEventListener('click', () => {
            fields.splice(index, 1);
            renderFields();
            updateAllDependencyDropdowns();
        });

        container.appendChild(clone);
    });
}

function addFieldRow() {
    const nextNum = fields.length + 1;
    fields.push({
        key: 'field_' + nextNum,
        name: 'field_' + nextNum,
        label: 'Zusatzfeld ' + nextNum,
        type: 'text',
        required: false,
        placeholder: '',
        options: [],
        depends_on: null,
        ci_type: null,
        source_field: null,
        ci_attribute: null,
        read_only: false
    });
    renderFields();
    updateAllDependencyDropdowns();
}

function onFieldTypeChange(selectElem) {
    const row = selectElem.closest('.field-row');
    const val = selectElem.value;
    row.querySelector('.field-options-group').style.display = val === 'select' ? 'block' : 'none';
    row.querySelector('.field-cmdb-ci-group').style.display = val === 'cmdb_ci' ? 'block' : 'none';
    row.querySelector('.field-cmdb-attr-group').style.display = val === 'cmdb_attribute' ? 'grid' : 'none';
}

// 5. Mehrstufiger Genehmigungsworkflow-Builder (F-015)
let workflowDefinition = null;
try {
    const rawWf = document.getElementById('workflow_definition_json').value;
    workflowDefinition = rawWf ? JSON.parse(rawWf) : null;
} catch (e) {
    workflowDefinition = null;
}

let workflowSteps = [];
if (workflowDefinition) {
    if (Array.isArray(workflowDefinition.steps)) {
        workflowSteps = workflowDefinition.steps;
    } else if (Array.isArray(workflowDefinition)) {
        workflowSteps = workflowDefinition;
    }
}

const wfContainer = document.getElementById('workflow-steps-container');
const wfTemplate = document.getElementById('workflow-step-template');
const wfNotice = document.getElementById('no-steps-notice');

function renderWorkflowSteps() {
    if (!wfContainer) return;
    wfContainer.innerHTML = '';
    if (workflowSteps.length === 0) {
        if (wfNotice) wfNotice.style.display = 'block';
        return;
    }
    if (wfNotice) wfNotice.style.display = 'none';

    workflowSteps.forEach((step, index) => {
        const clone = wfTemplate.content.cloneNode(true);
        const row = clone.querySelector('.step-row');

        step.step_number = index + 1;
        step.step_key = step.step_key || `step_${index + 1}`;
        step.step_type = step.step_type || 'approval';
        if (!Array.isArray(step.depends_on)) {
            step.depends_on = [];
        }
        if (step.is_visible_to_requester === undefined) {
            step.is_visible_to_requester = true;
        }

        row.querySelector('.step-index-badge').textContent = `Schritt #${index + 1}`;
        row.querySelector('.step-key').value = step.step_key;
        row.querySelector('.step-type').value = step.step_type;
        row.querySelector('.step-name').value = step.name || `Schritt ${index + 1}`;
        row.querySelector('.step-visible-requester').checked = !!step.is_visible_to_requester;

        // Typ-Spezifische Sichtbarkeiten
        function updateTypeConfig(type) {
            row.querySelector('.step-type-config-approval').style.display = type === 'approval' ? 'block' : 'none';
            row.querySelector('.step-type-config-subrequest').style.display = type === 'sub_request' ? 'block' : 'none';
            row.querySelector('.step-type-config-subtask').style.display = type === 'subtask' ? 'block' : 'none';
            row.querySelector('.step-type-config-webhook').style.display = type === 'webhook' ? 'block' : 'none';

            const typeBadges = {
                'approval': 'Genehmigung',
                'sub_request': 'Unterauftrag',
                'subtask': 'Teilaufgabe',
                'webhook': 'Aktion (Webhook)'
            };
            row.querySelector('.step-type-badge').textContent = typeBadges[type] || type;
        }
        updateTypeConfig(step.step_type);

        // 1. Approval Config
        row.querySelector('.step-approver-source').value = step.approver_source || 'role';
        row.querySelector('.step-role-slug').value = step.role_slug || 'approver';
        row.querySelector('.step-source-ci-field').value = step.source_ci_field || '';
        row.querySelector('.step-user-id').value = step.user_id || '';
        row.querySelector('.step-deputy-user-id').value = step.deputy_user_id || '';
        row.querySelector('.step-position-id').value = step.position_id || '';
        row.querySelector('.step-custom-group-id').value = step.custom_group_id || '';
        row.querySelector('.step-ldap-group-name').value = step.ldap_group_name || '';
        row.querySelector('.step-auto-approve').checked = !!step.auto_approve_if_requester;

        const roleConfig = row.querySelector('.step-role-config');
        const ciConfig = row.querySelector('.step-ci-config');
        const userConfig = row.querySelector('.step-user-config');
        const deputyConfig = row.querySelector('.step-deputy-config');
        const posConfig = row.querySelector('.step-position-config');
        const groupConfig = row.querySelector('.step-custom-group-config');
        const ldapConfig = row.querySelector('.step-ldap-group-config');

        function updateSourceConfig(source) {
            roleConfig.style.display = source === 'role' ? 'block' : 'none';
            ciConfig.style.display = source === 'ci_owner' ? 'block' : 'none';
            userConfig.style.display = source === 'user' ? 'block' : 'none';
            deputyConfig.style.display = source === 'user' ? 'block' : 'none';
            posConfig.style.display = source === 'irm_position' ? 'block' : 'none';
            groupConfig.style.display = source === 'custom_group' ? 'block' : 'none';
            ldapConfig.style.display = source === 'ldap_group' ? 'block' : 'none';
        }
        updateSourceConfig(step.approver_source || 'role');

        // 2. Sub-Request Config
        const subReqTpl = row.querySelector('.step-subrequest-template');
        const subReqTitle = row.querySelector('.step-subrequest-title');
        if (subReqTpl) subReqTpl.value = step.sub_request_catalog_item_id || '';
        if (subReqTitle) subReqTitle.value = step.sub_request_title_template || '';

        // 3. Subtask Config
        const subtaskTitle = row.querySelector('.step-subtask-title');
        const subtaskGroup = row.querySelector('.step-subtask-group');
        if (subtaskTitle) subtaskTitle.value = step.subtask_title || '';
        if (subtaskGroup) subtaskGroup.value = step.subtask_assigned_group || '';

        // 4. Webhook Config
        const webhookEvent = row.querySelector('.step-webhook-event');
        if (webhookEvent) webhookEvent.value = step.webhook_event || '';

        // Abhängigkeiten (DAG)
        const dependsList = row.querySelector('.step-depends-list');
        const dependsEmpty = row.querySelector('.step-depends-empty');
        dependsList.innerHTML = '';
        const otherSteps = workflowSteps.filter((s, i) => i !== index);
        if (otherSteps.length === 0) {
            dependsEmpty.style.display = 'block';
        } else {
            dependsEmpty.style.display = 'none';
            otherSteps.forEach(other => {
                const depKey = other.step_key || `step_${other.step_number}`;
                const lbl = document.createElement('label');
                lbl.style.cssText = 'display:inline-flex;align-items:center;gap:0.35rem;cursor:pointer;background:#fff;padding:2px 8px;border:1px solid #cbd5e1;border-radius:4px;';

                const chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.value = depKey;
                chk.checked = Array.isArray(step.depends_on) && step.depends_on.includes(depKey);
                chk.addEventListener('change', () => {
                    if (!Array.isArray(step.depends_on)) step.depends_on = [];
                    if (chk.checked) {
                        if (!step.depends_on.includes(depKey)) step.depends_on.push(depKey);
                    } else {
                        step.depends_on = step.depends_on.filter(k => k !== depKey);
                    }
                });

                const span = document.createElement('span');
                span.textContent = `${other.name || depKey} [${depKey}]`;

                lbl.appendChild(chk);
                lbl.appendChild(span);
                dependsList.appendChild(lbl);
            });
        }

        // Bedingung
        const condEnabled = row.querySelector('.step-cond-enabled');
        const condGroup = row.querySelector('.step-cond-group');
        const condFieldSelect = row.querySelector('.step-cond-field');
        const condOp = row.querySelector('.step-cond-operator');
        const condVal = row.querySelector('.step-cond-value');

        const savedCondField = (step.condition && typeof step.condition === 'object') ? (step.condition.field || '') : '';
        populateCustomFieldSelect(condFieldSelect, null, savedCondField);

        if (step.condition && typeof step.condition === 'object') {
            condEnabled.checked = true;
            condGroup.style.display = 'grid';
            condFieldSelect.value = savedCondField;
            condOp.value = step.condition.operator || 'equals';
            condVal.value = step.condition.value !== undefined ? step.condition.value : '';
        }

        function updateCondition() {
            if (condEnabled.checked) {
                condGroup.style.display = 'grid';
                step.condition = {
                    field: condFieldSelect.value.trim(),
                    operator: condOp.value,
                    value: condVal.value
                };
            } else {
                condGroup.style.display = 'none';
                step.condition = null;
            }
        }
        condEnabled.addEventListener('change', updateCondition);
        condFieldSelect.addEventListener('change', updateCondition);
        condOp.addEventListener('change', updateCondition);
        condVal.addEventListener('input', updateCondition);

        // Event-Listeners
        row.querySelector('.step-name').addEventListener('input', e => {
            step.name = e.target.value;
            const keyInput = row.querySelector('.step-key');
            if (!step._customKey && (step.step_key === '' || step.step_key.startsWith('step_'))) {
                const slug = e.target.value.toLowerCase()
                    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
                    .replace(/[^a-z0-9_]+/g, '_')
                    .replace(/^_+|_+$/g, '');
                if (slug) {
                    step.step_key = slug;
                    keyInput.value = slug;
                }
            }
        });
        row.querySelector('.step-key').addEventListener('input', e => {
            step._customKey = true;
            step.step_key = e.target.value.trim();
        });
        row.querySelector('.step-type').addEventListener('change', e => {
            step.step_type = e.target.value;
            updateTypeConfig(e.target.value);
        });
        row.querySelector('.step-visible-requester').addEventListener('change', e => {
            step.is_visible_to_requester = e.target.checked;
        });

        row.querySelector('.step-approver-source').addEventListener('change', e => {
            step.approver_source = e.target.value;
            updateSourceConfig(e.target.value);
        });
        row.querySelector('.step-role-slug').addEventListener('input', e => { step.role_slug = e.target.value; });
        row.querySelector('.step-source-ci-field').addEventListener('input', e => { step.source_ci_field = e.target.value; });
        row.querySelector('.step-user-id').addEventListener('change', e => { step.user_id = e.target.value ? parseInt(e.target.value, 10) : null; });
        row.querySelector('.step-deputy-user-id').addEventListener('change', e => { step.deputy_user_id = e.target.value ? parseInt(e.target.value, 10) : null; });
        row.querySelector('.step-position-id').addEventListener('change', e => { step.position_id = e.target.value ? parseInt(e.target.value, 10) : null; });
        row.querySelector('.step-custom-group-id').addEventListener('change', e => { step.custom_group_id = e.target.value ? parseInt(e.target.value, 10) : null; });
        row.querySelector('.step-ldap-group-name').addEventListener('input', e => { step.ldap_group_name = e.target.value.trim() !== '' ? e.target.value.trim() : null; });
        row.querySelector('.step-auto-approve').addEventListener('change', e => { step.auto_approve_if_requester = e.target.checked; });

        if (subReqTpl) {
            subReqTpl.addEventListener('change', e => {
                step.sub_request_catalog_item_id = e.target.value ? parseInt(e.target.value, 10) : null;
            });
        }
        if (subReqTitle) {
            subReqTitle.addEventListener('input', e => {
                step.sub_request_title_template = e.target.value.trim() !== '' ? e.target.value : null;
            });
        }
        if (subtaskTitle) {
            subtaskTitle.addEventListener('input', e => { step.subtask_title = e.target.value; });
        }
        if (subtaskGroup) {
            subtaskGroup.addEventListener('input', e => { step.subtask_assigned_group = e.target.value; });
        }
        if (webhookEvent) {
            webhookEvent.addEventListener('input', e => { step.webhook_event = e.target.value; });
        }

        row.querySelector('.delete-step-btn').addEventListener('click', () => {
            workflowSteps.splice(index, 1);
            renderWorkflowSteps();
        });

        wfContainer.appendChild(clone);
    });
}

function addWorkflowStepRow() {
    const nextNum = workflowSteps.length + 1;
    workflowSteps.push({
        step_number: nextNum,
        step_key: `step_${nextNum}`,
        name: `Schritt ${nextNum}`,
        step_type: 'approval',
        depends_on: [],
        is_visible_to_requester: true,
        approver_source: 'role',
        role_slug: 'approver',
        source_ci_field: null,
        auto_approve_if_requester: true,
        condition: null,
        user_id: null,
        deputy_user_id: null,
        position_id: null,
        custom_group_id: null,
        ldap_group_name: null,
        sub_request_catalog_item_id: null,
        sub_request_title_template: null,
        subtask_assigned_group: 'Desktop Support',
        subtask_title: `Teilaufgabe ${nextNum}`,
        webhook_event: 'workflow.action'
    });
    renderWorkflowSteps();
}

// Subtask-Templates (Option C)
let subtasks = <?= $initialSubtasksJson ?> || [];
if (!Array.isArray(subtasks)) {
    subtasks = [];
}

function renderSubtasks() {
    const stContainer = document.getElementById('subtasks-container');
    const noSubtasks = document.getElementById('no-subtasks-notice');
    stContainer.innerHTML = '';

    if (subtasks.length === 0) {
        noSubtasks.style.display = 'block';
        return;
    }
    noSubtasks.style.display = 'none';

    const template = document.getElementById('subtask-row-template');

    subtasks.forEach((st, index) => {
        const clone = template.content.cloneNode(true);
        const row = clone.querySelector('.subtask-row');

        const titleInput = row.querySelector('.subtask-title');
        titleInput.value = st.title || '';
        titleInput.addEventListener('input', (e) => {
            st.title = e.target.value;
        });

        const groupInput = row.querySelector('.subtask-group');
        groupInput.value = st.assigned_group || '';
        groupInput.addEventListener('input', (e) => {
            st.assigned_group = e.target.value;
        });

        row.querySelector('.delete-subtask-btn').addEventListener('click', () => {
            subtasks.splice(index, 1);
            renderSubtasks();
        });

        stContainer.appendChild(clone);
    });
}

function addSubtaskRow() {
    subtasks.push({
        title: '',
        assigned_group: '1st-Level Support'
    });
    renderSubtasks();
    const inputs = document.querySelectorAll('#subtasks-container .subtask-title');
    if (inputs.length > 0) {
        inputs[inputs.length - 1].focus();
    }
}

// Formular-Submit: JSON serialisieren
document.getElementById('template-form').addEventListener('submit', function(e) {
    // Schema serialisieren
    document.getElementById('form_schema_json').value = JSON.stringify(fields);
    // Workflow-Definition serialisieren
    if (workflowSteps.length > 0) {
        document.getElementById('workflow_definition_json').value = JSON.stringify({ steps: workflowSteps });
    } else {
        document.getElementById('workflow_definition_json').value = '';
    }
    // Subtasks serialisieren
    const validSubtasks = subtasks.filter(s => s.title && s.title.trim() !== '');
    document.getElementById('subtask_templates_json').value = JSON.stringify(validSubtasks);
});

function filterCategoriesByServiceCenter() {
    const scSelect = document.getElementById('default_service_center_id');
    const catSelect = document.getElementById('category');
    if (!catSelect || catSelect.tagName !== 'SELECT') return;

    const selectedScId = scSelect ? scSelect.value : '';
    const currentVal = catSelect.value;
    let hasCurrentVisible = false;

    for (let i = 0; i < catSelect.options.length; i++) {
        const opt = catSelect.options[i];
        if (!opt.value) continue;
        const isGlobal = opt.getAttribute('data-global') === '1';
        const centersStr = opt.getAttribute('data-centers') || '';
        const centers = centersStr ? centersStr.split(',') : [];

        let visible = false;
        if (!selectedScId) {
            visible = true;
        } else if (isGlobal || centers.includes(selectedScId)) {
            visible = true;
        }

        opt.hidden = !visible;
        opt.disabled = !visible;

        if (visible && opt.value === currentVal) {
            hasCurrentVisible = true;
        }
    }

    if (!hasCurrentVisible && currentVal) {
        const selectedOpt = catSelect.querySelector(`option[value="${CSS.escape(currentVal)}"]`);
        if (selectedOpt && selectedOpt.hidden) {
            catSelect.value = '';
        }
    }
}

// Initialisierung
updateCalculatedPriority();
onTemplateTypeChanged();
renderFields();
renderWorkflowSteps();
renderSubtasks();
updateAllDependencyDropdowns();
filterCategoriesByServiceCenter();
</script>
