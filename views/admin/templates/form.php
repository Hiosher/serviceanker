<?php
declare(strict_types=1);

use App\Core\Session;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\Priority;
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
 * @var list<\App\Models\TicketCategory>|null $structuredCategories
 * @var list<CustomFieldType> $customFieldTypes
 * @var list<ChangeDeploymentType> $deploymentTypes
 * @var list<ServiceCenter> $serviceCenters
 * @var list<ServiceCatalogItem>|null $allTemplates
 * @var list<\App\Models\OrgPosition>|null $allPositions
 * @var list<\App\Models\CustomGroup>|null $allCustomGroups
 * @var list<\App\Models\LdapGroupMapping>|null $allLdapGroups
 * @var list<\App\Models\User>|null $allUsers
 */
$deploymentTypes = $deploymentTypes ?? [];
$serviceCenters = $serviceCenters ?? [];
$allTemplates = $allTemplates ?? [];
$allPositions = $allPositions ?? [];
$allCustomGroups = $allCustomGroups ?? [];
$allLdapGroups = $allLdapGroups ?? [];
$allUsers = $allUsers ?? [];
$structuredCategories = $structuredCategories ?? [];

$csrfToken = Session::getCsrfToken();
$currentType = $item?->templateType ?? $defaultType;
$currentImpact = $item?->defaultImpact ?? Impact::LOW;
$currentUrgency = $item?->defaultUrgency ?? Urgency::MEDIUM;
$initialPriority = Priority::fromImpactAndUrgency($currentImpact, $currentUrgency);
$initialPriorityClass = match ($initialPriority) {
    Priority::P1_CRITICAL => 'badge-priority-p1',
    Priority::P2_HIGH     => 'badge-priority-p2',
    Priority::P3_MEDIUM   => 'badge-priority-p3',
    Priority::P4_LOW      => 'badge-priority-p4',
};

$actionUrl = ($isEdit && $item !== null) ? '/admin/templates/' . (int) $item->id : '/admin/templates';
$initialSchemaJson = (string) json_encode($item?->formSchema ?? [], JSON_UNESCAPED_UNICODE);
$initialWorkflowJson = (string) json_encode($item?->workflowDefinition ?? null, JSON_UNESCAPED_UNICODE);
$initialSubtasksJson = (string) json_encode($item?->subtaskTemplates ?? [], JSON_UNESCAPED_UNICODE);
?>
<div class="card">
    <div class="card-header flex-between">
        <h2><?= $isEdit ? 'Vorlage bearbeiten' : 'Neue Vorlage' ?></h2>
        <a href="/admin/templates" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück
        </a>
    </div>

    <div class="card-body">
        <form method="post"
              action="<?= e($actionUrl) ?>"
              id="template-form"
              data-admin-template-form
              data-is-edit="<?= $isEdit ? '1' : '0' ?>"
              data-initial-schema="<?= e($initialSchemaJson) ?>"
              data-initial-workflow="<?= e($initialWorkflowJson) ?>"
              data-initial-subtasks="<?= e($initialSubtasksJson) ?>"
              class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">
            <input type="hidden" name="workflow_definition_json" id="workflow_definition_json" value="<?= e($initialWorkflowJson) ?>">
            <input type="hidden" name="subtask_templates_json" id="subtask_templates_json" value="<?= e($initialSubtasksJson) ?>">

            <fieldset class="schema-fieldset">
                <legend>Typ *</legend>
                <div class="adm-tpl-radio-group">
                    <label class="radio-inline-label fw-bold">
                        <input type="radio" name="template_type" value="service_request" id="type_request"
                               <?= $currentType === TicketType::SERVICE_REQUEST ? 'checked' : '' ?>>
                        <span>Anfrage</span>
                    </label>
                    <label class="radio-inline-label fw-bold">
                        <input type="radio" name="template_type" value="incident" id="type_incident"
                               <?= $currentType === TicketType::INCIDENT ? 'checked' : '' ?>>
                        <span>Störung</span>
                    </label>
                    <label class="radio-inline-label fw-bold">
                        <input type="radio" name="template_type" value="change" id="type_change"
                               <?= $currentType === TicketType::CHANGE ? 'checked' : '' ?>>
                        <span>Änderung (RFC)</span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset">
                <legend>Stammdaten</legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="name">Name *</label>
                        <input type="text" id="name" name="name" class="form-control" required minlength="3" maxlength="150"
                               value="<?= e((string) ($item?->name ?? '')) ?>"
                               placeholder="z. B. VPN-Zugang oder Hardware-Bestellung">
                    </div>

                    <div class="form-group">
                        <label for="slug">Kürzel (Slug) *</label>
                        <input type="text" id="slug" name="slug" class="form-control text-mono" required maxlength="100"
                               value="<?= e((string) ($item?->slug ?? '')) ?>"
                               placeholder="z. B. vpn-verbindungsabbruch"
                               pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                               title="Nur Kleinbuchstaben, Zahlen und Bindestriche erlaubt.">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="category">Kategorie *</label>
                        <?php if ($structuredCategories !== []): ?>
                            <select id="category" name="category" class="form-control" data-no-search="true" required>
                                <option value="">– Kategorie auswählen –</option>
                                <?php
                                $foundCurrent = false;
                                foreach ($structuredCategories as $scat):
                                    $isSelected = ($item?->category === $scat->name);
                                    if ($isSelected) {
                                        $foundCurrent = true;
                                    }
                                ?>
                                    <option value="<?= e((string) $scat->name) ?>"
                                            data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                            data-centers="<?= e(implode(',', array_map('strval', $scat->serviceCenterIds))) ?>"
                                            <?= $isSelected ? 'selected' : '' ?>>
                                        <?= e((string) $scat->name) ?><?= $scat->isGlobal ? ' (Global)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($item !== null && $item->category !== '' && !$foundCurrent): ?>
                                    <option value="<?= e((string) $item->category) ?>" selected data-global="1">
                                        <?= e((string) $item->category) ?> (Bestand)
                                    </option>
                                <?php endif; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" id="category" name="category" class="form-control" required maxlength="100"
                                   value="<?= e((string) ($item?->category ?? '')) ?>"
                                   list="category-suggestions"
                                   placeholder="z. B. Netzwerk &amp; VPN, Arbeitsplatz, Cloud">
                            <datalist id="category-suggestions">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e((string) $cat) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="sort_order">Reihenfolge</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control" min="0" max="99999"
                               value="<?= (int) ($item?->sortOrder ?? 100) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Beschreibung *</label>
                    <textarea id="description" name="description" rows="2" class="form-control" required
                              placeholder="Kurze fachliche Erläuterung der Vorlage..."><?= e((string) ($item?->description ?? '')) ?></textarea>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_service_center_id">Standard-Service-Center (Zielzuordnung)</label>
                        <select id="default_service_center_id" name="default_service_center_id" class="form-control">
                            <option value="">– Kein spezielles Center (Fallback) –</option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($item?->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="keywords">Suchbegriffe</label>
                        <input type="text" id="keywords" name="keywords" class="form-control" maxlength="500"
                               value="<?= e((string) ($item?->keywords ?? '')) ?>"
                               placeholder="z. B. maus, tastatur, peripherie, display, vpn, homeoffice">
                    </div>
                </div>

                <div class="adm-tpl-options-stack">
                    <label class="adm-tpl-check-card">
                        <input type="checkbox" name="is_public" value="1" <?= ($item?->isPublic ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong>Im Self-Service-Portal anbieten</strong>
                            <span class="adm-tpl-check-hint">Ermöglicht Meldern, diese Vorlage im Portal auszuwählen. Wenn deaktiviert, steht die Vorlage nur Bearbeitern zur Verfügung.</span>
                        </span>
                    </label>

                    <div id="section-approval" class="<?= $currentType === TicketType::INCIDENT ? 'd-none' : '' ?>">
                        <label class="adm-tpl-check-card">
                            <input type="checkbox" name="requires_approval" id="requires_approval" value="1" <?= ($item?->requiresApproval ?? false) ? 'checked' : '' ?>>
                            <span class="adm-tpl-check-body">
                                <strong>Gesteuerten Workflow / Genehmigungsprozess aktivieren</strong>
                                <span class="adm-tpl-check-hint">Aktiviert den Workflow-Editor für mehrstufige Genehmigungen, Unteraufträge und automatisierte Aktionen. Ohne eigene Schritte greift die Standard-Freigabe.</span>
                            </span>
                        </label>
                    </div>

                    <label class="adm-tpl-check-card">
                        <input type="checkbox" name="is_csat_enabled" value="1" <?= ($item?->isCsatEnabled ?? false) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong>Zufriedenheitsbefragung (CSAT) anfordern</strong>
                            <span class="adm-tpl-check-hint">Sendet nach Lösungsbestätigung automatisch eine Zufriedenheitsumfrage an den Melder.</span>
                        </span>
                    </label>

                    <label class="adm-tpl-check-card">
                        <input type="hidden" name="is_sla_enabled_present" value="1">
                        <input type="checkbox" name="is_sla_enabled" value="1" <?= ($item?->isSlaEnabled ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong>Fristenüberwachung (SLA) aktivieren</strong>
                            <span class="adm-tpl-check-hint">Wenn deaktiviert, werden für Tickets dieser Vorlage keine Reaktions- und Lösungsfristen berechnet.</span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-incident-texts">
                <legend>Standardtexte</legend>
                <div class="form-group">
                    <label for="default_title_prefix">Standard-Betreff</label>
                    <input type="text" id="default_title_prefix" name="default_title_prefix" class="form-control" maxlength="150"
                           value="<?= e((string) ($item?->defaultTitlePrefix ?? '')) ?>"
                           placeholder="z. B. [Störung] VPN-Verbindungsabbruch: ">
                </div>

                <div class="form-group">
                    <label for="default_description_template">Standard-Beschreibung / Checkliste</label>
                    <textarea id="default_description_template" name="default_description_template" rows="5" class="form-control"
                              placeholder="Checkliste zur Fehleranalyse (z. B. Fehlermeldung, betroffenes Gerät, durchgeführte Prüfschritte)"><?= e((string) ($item?->defaultDescriptionTemplate ?? '')) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset <?= $currentType === TicketType::CHANGE ? '' : 'd-none' ?>" id="section-change-defaults">
                <legend>Änderungs-Spezifika &amp; Standard-Pläne (RFC)</legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_change_category">Standard-Änderungsart</label>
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
                        <label for="default_target_type">Vorausgewählte Zielzuordnung</label>
                        <select id="default_target_type" name="default_target_type" class="form-control">
                            <option value="">– Standard (Inventar-Geräte) –</option>
                            <?php foreach (ChangeTargetType::cases() as $tt): ?>
                                <option value="<?= e($tt->value) ?>" <?= ($item?->defaultTargetType === $tt) ? 'selected' : '' ?>>
                                    <?= e($tt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="default_deployment_type_id">Standard-Ausbringungstyp</label>
                        <select id="default_deployment_type_id" name="default_deployment_type_id" class="form-control">
                            <option value="">– Keiner vorausgewählt –</option>
                            <?php foreach ($deploymentTypes as $dt): ?>
                                <option value="<?= (int) $dt->id ?>" <?= ($item?->defaultDeploymentTypeId === $dt->id) ? 'selected' : '' ?>>
                                    <?= e((string) $dt->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="default_rollback_template">Standard-Rückfallplan (Rollback)</label>
                    <textarea id="default_rollback_template" name="default_rollback_template" rows="3" class="form-control"
                              placeholder="Vordefinierte Schritte zur Wiederherstellung des Ausgangszustands bei Fehlschlag..."><?= e((string) ($item?->defaultRollbackTemplate ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="default_test_plan_template">Standard-Test- &amp; Validierungsplan</label>
                    <textarea id="default_test_plan_template" name="default_test_plan_template" rows="3" class="form-control"
                              placeholder="Vordefinierte Prüfschritte nach Durchführung der Änderung..."><?= e((string) ($item?->defaultTestPlanTemplate ?? '')) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset">
                <legend>Priorität</legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_impact">Auswirkung *</label>
                        <select id="default_impact" name="default_impact" class="form-control" required>
                            <?php foreach ($impacts as $impact): ?>
                                <option value="<?= e($impact->value) ?>" <?= $impact === $currentImpact ? 'selected' : '' ?>>
                                    <?= e($impact->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="default_urgency">Dringlichkeit *</label>
                        <select id="default_urgency" name="default_urgency" class="form-control" required>
                            <?php foreach ($urgencies as $urgency): ?>
                                <option value="<?= e($urgency->value) ?>" <?= $urgency === $currentUrgency ? 'selected' : '' ?>>
                                    <?= e($urgency->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="adm-tpl-priority-preview">
                    <span class="fw-bold">Berechnete Standard-Priorität:</span>
                    <span id="priority-preview-badge" class="badge <?= e($initialPriorityClass) ?>"><?= e($initialPriority->label()) ?></span>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-form-builder">
                <legend>Zusatzfelder</legend>
                <div class="adm-tpl-builder-toolbar-end">
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-field">
                        <?= svg_icon('plus') ?> Zusatzfeld hinzufügen
                    </button>
                </div>

                <div id="fields-container" class="adm-tpl-item-list"></div>

                <div id="no-fields-notice" class="adm-tpl-empty-box d-none">
                    Keine Zusatzfelder vorhanden.
                </div>
            </fieldset>

            <fieldset class="schema-fieldset <?= ($currentType === TicketType::INCIDENT || !($item?->requiresApproval ?? false)) ? 'd-none' : '' ?>" id="section-workflow-builder">
                <legend>Ablauf- &amp; Genehmigungsworkflow</legend>
                <div class="adm-tpl-builder-toolbar">
                    <span class="form-hint text-muted">Mehrstufige Genehmigungen, Unteraufträge, Teilaufgaben und automatisierte Aktionen (Webhooks).</span>
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-workflow-step">
                        <?= svg_icon('plus') ?> Schritt hinzufügen
                    </button>
                </div>

                <div id="workflow-steps-container" class="adm-tpl-item-list"></div>

                <div id="no-steps-notice" class="adm-tpl-empty-box d-none">
                    Keine Workflow-Schritte definiert (Standard: einfache Rollengenehmigung).
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-subtasks-builder">
                <legend>Automatische Teilaufgaben</legend>
                <div class="adm-tpl-builder-toolbar">
                    <span class="form-hint text-muted">Vordefinierte Teilaufgaben, die bei Erstellung eines Tickets aus dieser Vorlage automatisch angelegt werden.</span>
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-subtask">
                        <?= svg_icon('plus') ?> Teilaufgabe hinzufügen
                    </button>
                </div>

                <div id="subtasks-container" class="adm-tpl-item-list"></div>

                <div id="no-subtasks-notice" class="adm-tpl-empty-box d-none">
                    Keine automatischen Teilaufgaben für diese Vorlage definiert.
                </div>
            </fieldset>

            <div class="form-actions-end">
                <a href="/admin/templates" class="btn btn-secondary">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save') ?> <?= $isEdit ? 'Speichern' : 'Vorlage anlegen' ?>
                </button>
            </div>
        </form>
    </div>
</div>

<datalist id="ldap-groups-datalist">
    <?php foreach ($allLdapGroups as $lg): ?>
        <option value="<?= e((string) $lg->groupName) ?>"><?= e((string) $lg->groupDn) ?></option>
    <?php endforeach; ?>
</datalist>

<template id="subtask-row-template">
    <div class="adm-tpl-subtask-item adm-tpl-item-card">
        <div class="adm-tpl-subtask-grid">
            <div class="form-group mb-0">
                <label>Titel der Teilaufgabe *</label>
                <input type="text" class="form-control form-control-sm subtask-title" placeholder="z. B. Benutzerkonto einrichten oder Hardware bereitstellen" required>
            </div>
            <div class="form-group mb-0">
                <label>Zuständige Gruppe / Rolle</label>
                <input type="text" class="form-control form-control-sm subtask-group" placeholder="z. B. 1st-Level Support, IT-Infrastruktur">
            </div>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-subtask-btn" title="Teilaufgabe entfernen">
                <?= svg_icon('trash') ?> Entfernen
            </button>
        </div>
    </div>
</template>

<template id="field-row-template">
    <div class="adm-tpl-field-item adm-tpl-item-card">
        <div class="flex-between adm-tpl-item-header">
            <span class="badge badge-neutral text-mono field-index-badge">Zusatzfeld 1</span>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-field-btn" title="Feld entfernen">
                <?= svg_icon('trash') ?> Entfernen
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-0">
                <label>Bezeichnung *</label>
                <input type="text" class="form-control form-control-sm field-label" required
                       placeholder="z. B. Kostenstelle oder Modell-Auswahl">
            </div>

            <div class="form-group mb-0">
                <label>Schlüssel (Key) *</label>
                <input type="text" class="form-control form-control-sm text-mono field-key" required
                       placeholder="z. B. cost_center oder laptop_model"
                       pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-0">
                <label>Typ *</label>
                <select class="form-control form-control-sm field-type">
                    <?php foreach ($customFieldTypes as $cft): ?>
                        <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label>Platzhalter</label>
                <input type="text" class="form-control form-control-sm field-placeholder"
                       placeholder="z. B. KST-1234">
            </div>
        </div>

        <div class="form-group mb-0 adm-tpl-subbox field-options-group d-none">
            <label>Optionen (kommagetrennt) *</label>
            <textarea class="form-control form-control-sm field-options" rows="2"
                      placeholder="Option 1, Option 2, Option 3"></textarea>
            <small class="text-muted">Mindestens zwei Optionen angeben.</small>
        </div>

        <div class="adm-tpl-subbox adm-tpl-subbox-accent field-cmdb-ci-group d-none">
            <div class="form-group mb-0">
                <label>Inventar-Objekttyp Einschränkung (CMDB, optional)</label>
                <select class="form-control form-control-sm field-ci-type">
                    <option value="">Alle Objekttypen</option>
                    <option value="software">Software</option>
                    <option value="server">Server</option>
                    <option value="hardware">Hardware / Arbeitsplatzgerät</option>
                    <option value="network">Netzwerk</option>
                    <option value="database">Datenbank</option>
                    <option value="cloud_service">Cloud-Dienst</option>
                    <option value="service">IT-Service</option>
                    <option value="storage">Speicher (Storage)</option>
                    <option value="other">Sonstiges</option>
                </select>
            </div>
        </div>

        <div class="adm-tpl-subbox adm-tpl-subbox-accent grid-two-col field-cmdb-attr-group d-none">
            <div class="form-group mb-0">
                <label>Quell-Inventarfeld (Schlüssel) *</label>
                <input type="text" class="form-control form-control-sm text-mono field-source-ci" placeholder="z. B. target_ci">
            </div>
            <div class="form-group mb-0">
                <label>Inventar-Attribut (z. B. ip_address, location, owner_name) *</label>
                <input type="text" class="form-control form-control-sm text-mono field-ci-attribute" placeholder="z. B. ip_address oder owner_name">
            </div>
            <div class="form-group mb-0 adm-tpl-span-full">
                <label class="radio-inline-label">
                    <input type="checkbox" class="field-read-only" value="1">
                    <span>Schreibgeschützt (vom Melder nicht veränderbar)</span>
                </label>
            </div>
        </div>

        <div class="adm-tpl-divider-block">
            <label class="radio-inline-label">
                <input type="checkbox" class="field-depends-enabled" value="1">
                <span>Bedingte Sichtbarkeit (Abhängigkeit von anderem Zusatzfeld)</span>
            </label>
            <div class="adm-tpl-subbox grid-two-col field-depends-group d-none">
                <div class="form-group mb-0">
                    <label>Abhängig von Zusatzfeld</label>
                    <select class="form-control form-control-sm field-depends-field" data-no-search="true">
                        <option value="">– Zusatzfeld auswählen –</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Operator</label>
                    <select class="form-control form-control-sm field-depends-operator" data-no-search="true">
                        <option value="equals">Gleich (=)</option>
                        <option value="not_equals">Ungleich (!=)</option>
                        <option value="is_not_empty">Nicht leer</option>
                        <option value="in">Enthalten in Liste</option>
                    </select>
                </div>
                <div class="form-group mb-0 adm-tpl-span-full">
                    <label>Erwarteter Wert</label>
                    <input type="text" class="form-control form-control-sm field-depends-value" placeholder="z. B. laptop">
                </div>
            </div>
        </div>

        <div class="adm-tpl-footer-flag">
            <label class="radio-inline-label">
                <input type="checkbox" class="field-required" value="1">
                <span>Pflichtfeld</span>
            </label>
        </div>
    </div>
</template>

<template id="workflow-step-template">
    <div class="adm-tpl-step-item adm-tpl-item-card">
        <div class="flex-between adm-tpl-item-header">
            <div class="action-group">
                <span class="badge badge-info text-mono step-index-badge">Schritt 1</span>
                <span class="badge badge-neutral step-type-badge">Genehmigung</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-step-btn" title="Schritt entfernen">
                <?= svg_icon('trash') ?> Entfernen
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-0">
                <label>Bezeichnung *</label>
                <input type="text" class="form-control form-control-sm step-name" required placeholder="z. B. Fachbereichsgenehmigung oder Hardware-Bereitstellung">
            </div>
            <div class="form-group mb-0">
                <label>Schlüssel (Key) *</label>
                <input type="text" class="form-control form-control-sm text-mono step-key" required placeholder="z. B. manager_approval" pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-0">
                <label>Typ *</label>
                <select class="form-control form-control-sm step-type" data-no-search="true">
                    <option value="approval">Genehmigung</option>
                    <option value="sub_request">Unterauftrag (Folgeticket)</option>
                    <option value="subtask">Teilaufgabe (Checkliste)</option>
                    <option value="webhook">Automatisierte Aktion (Webhook)</option>
                </select>
            </div>
            <div class="form-group mb-0 adm-tpl-align-bottom">
                <label class="radio-inline-label">
                    <input type="checkbox" class="step-visible-requester" value="1" checked>
                    <span>Für Melder sichtbar</span>
                </label>
            </div>
        </div>

        <div class="step-type-config-approval">
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Genehmiger-Quelle *</label>
                    <select class="form-control form-control-sm step-approver-source" data-no-search="true">
                        <option value="role">Rolle (RBAC)</option>
                        <option value="ci_owner">Inventar-Verantwortlicher (CMDB)</option>
                        <option value="user">Fester Benutzer (Person)</option>
                        <option value="irm_position">Organisatorische Stelle (IRM)</option>
                        <option value="custom_group">Berechtigungsgruppe (ServiceAnker)</option>
                        <option value="ldap_group">LDAP-Gruppe</option>
                    </select>
                </div>
                <div class="step-role-config form-group mb-0">
                    <label>Rollen-Kürzel (Slug) *</label>
                    <input type="text" class="form-control form-control-sm text-mono step-role-slug" placeholder="z. B. teamlead, approver, admin" value="approver">
                </div>
                <div class="step-ci-config form-group mb-0 d-none">
                    <label>Quell-Inventarfeld (Formularfeld) *</label>
                    <input type="text" class="form-control form-control-sm text-mono step-source-ci-field" placeholder="z. B. target_ci">
                </div>
                <div class="step-user-config form-group mb-0 d-none">
                    <label>Benutzer auswählen *</label>
                    <select class="form-control form-control-sm step-user-id">
                        <option value="">– Benutzer wählen –</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e((string) $u->fullName()) ?> (<?= e((string) $u->username) ?>, <?= e((string) $u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-deputy-config form-group mb-0 d-none">
                    <label>Stellvertreter für diesen Schritt (optional)</label>
                    <select class="form-control form-control-sm step-deputy-user-id">
                        <option value="">– Kein fester Schritt-Stellvertreter (nur Profil-Stellvertreter) –</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e((string) $u->fullName()) ?> (<?= e((string) $u->username) ?>, <?= e((string) $u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-position-config form-group mb-0 d-none">
                    <label>Organisatorische Stelle (IRM) *</label>
                    <select class="form-control form-control-sm step-position-id">
                        <option value="">– Stelle wählen –</option>
                        <?php foreach ($allPositions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>"><?= e((string) $pos->name) ?> (<?= e((string) $pos->code) ?><?= $pos->department !== null && $pos->department !== '' ? ', ' . e((string) $pos->department) : '' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-custom-group-config form-group mb-0 d-none">
                    <label>Berechtigungsgruppe (ServiceAnker) *</label>
                    <select class="form-control form-control-sm step-custom-group-id">
                        <option value="">– Berechtigungsgruppe wählen –</option>
                        <?php foreach ($allCustomGroups as $cg): ?>
                            <option value="<?= (int) $cg->id ?>"><?= e((string) $cg->name) ?> (<?= (int) $cg->memberCount ?> Mitglieder)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-ldap-group-config form-group mb-0 d-none">
                    <label>LDAP-Gruppenname *</label>
                    <input type="text" list="ldap-groups-datalist" class="form-control form-control-sm step-ldap-group-name" placeholder="z. B. SG_ITSM_Approvers">
                </div>
            </div>

            <div class="adm-tpl-footer-flag">
                <label class="radio-inline-label">
                    <input type="checkbox" class="step-auto-approve" value="1">
                    <span>Automatisch genehmigen, wenn Melder selbst Genehmiger, Verantwortlicher oder Stelleninhaber ist</span>
                </label>
            </div>
        </div>

        <div class="step-type-config-subrequest d-none">
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Katalog-Vorlage für Unterauftrag *</label>
                    <select class="form-control form-control-sm step-subrequest-template">
                        <option value="">– Vorlage wählen –</option>
                        <?php foreach ($allTemplates as $tpl): ?>
                            <option value="<?= (int) $tpl->id ?>"><?= e((string) $tpl->name) ?> (<?= e($tpl->templateType->label()) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Titel-Muster (optional)</label>
                    <input type="text" class="form-control form-control-sm step-subrequest-title" placeholder="z. B. Hardwarebeschaffung für neuen Mitarbeitenden">
                </div>
            </div>
        </div>

        <div class="step-type-config-subtask d-none">
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Titel der Teilaufgabe *</label>
                    <input type="text" class="form-control form-control-sm step-subtask-title" placeholder="z. B. Gerät im Lager kommissionieren">
                </div>
                <div class="form-group mb-0">
                    <label>Zuständiges Team (Gruppe) *</label>
                    <input type="text" class="form-control form-control-sm step-subtask-group" placeholder="z. B. Desktop Support, Netzwerk">
                </div>
            </div>
        </div>

        <div class="step-type-config-webhook d-none">
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Event-Name / Aktion *</label>
                    <input type="text" class="form-control form-control-sm text-mono step-webhook-event" placeholder="z. B. workflow.provision_user">
                </div>
            </div>
        </div>

        <div class="step-depends-box adm-tpl-subbox">
            <div class="adm-tpl-subbox-title">
                Voraussetzungen (startet erst, wenn alle markierten Schritte abgeschlossen sind):
            </div>
            <div class="step-depends-list adm-tpl-depends-list"></div>
            <div class="step-depends-empty text-muted adm-tpl-depends-empty">
                Keine anderen Schritte vorhanden (Startschritt – startet sofort).
            </div>
        </div>

        <div class="adm-tpl-divider-block">
            <label class="radio-inline-label">
                <input type="checkbox" class="step-cond-enabled" value="1">
                <span>Bedingte Ausführung (Abhängigkeit von Zusatzfeld)</span>
            </label>
            <div class="step-cond-group adm-tpl-subbox grid-two-col d-none">
                <div class="form-group mb-0">
                    <label>Abhängig von Zusatzfeld</label>
                    <select class="form-control form-control-sm step-cond-field" data-no-search="true">
                        <option value="">– Zusatzfeld auswählen –</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Operator</label>
                    <select class="form-control form-control-sm step-cond-operator" data-no-search="true">
                        <option value="equals">Gleich (=)</option>
                        <option value="not_equals">Ungleich (!=)</option>
                        <option value="is_not_empty">Nicht leer</option>
                        <option value="in">Enthalten in Liste</option>
                    </select>
                </div>
                <div class="form-group mb-0 adm-tpl-span-full">
                    <label>Erwarteter Wert</label>
                    <input type="text" class="form-control form-control-sm step-cond-value" placeholder="z. B. enterprise">
                </div>
            </div>
        </div>
    </div>
</template>
