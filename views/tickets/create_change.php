<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;

/**
 * @var list<\App\Models\ServiceCatalogItem> $changeTemplates
 * @var \App\Models\ServiceCatalogItem|null $selectedTemplate
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var list<\App\Models\ConfigurationItem> $assets
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\Problem> $problems
 * @var list<\App\Models\Problem> $problemTickets
 * @var \App\Models\Problem|null $prefilledProblem
 * @var list<int> $prefilledAssetIds
 * @var list<\App\Models\KnownError> $knownErrors
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 */

$changeTemplates   = $changeTemplates ?? [];
$selectedTemplate  = $selectedTemplate ?? null;
$deploymentTypes   = $deploymentTypes ?? [];
$assets            = $assets ?? [];
$services          = $services ?? [];
$problems          = $problems ?? $problemTickets ?? [];
$prefilledProblem  = $prefilledProblem ?? null;
$prefilledAssetIds = $prefilledAssetIds ?? [];
$knownErrors       = $knownErrors ?? [];
$serviceCenters    = $serviceCenters ?? [];
$impacts           = $impacts ?? Impact::cases();
$urgencies         = $urgencies ?? Urgency::cases();

$nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$defaultStart = $nowUtc->modify('+1 day')->setTime(20, 0)->format('Y-m-d\TH:i');
$defaultEnd   = $nowUtc->modify('+1 day')->setTime(22, 0)->format('Y-m-d\TH:i');

$initialCategory   = $selectedTemplate?->defaultChangeCategory ?? ChangeCategory::UPDATE;
$initialTargetType = $selectedTemplate?->defaultTargetType ?? ChangeTargetType::CMDB_ASSETS;
$initialDepTypeId  = $selectedTemplate?->defaultDeploymentTypeId;
$initialRisk       = $selectedTemplate?->defaultRiskLevel ?? ChangeRiskLevel::MEDIUM;

// Priorität aus dem verknüpften Problem ableiten, falls keine Vorlage gewählt ist
$derivedImpact = Impact::MEDIUM;
$derivedUrgency = Urgency::MEDIUM;
if ($prefilledProblem !== null) {
    match ($prefilledProblem->priority) {
        Priority::P1_CRITICAL => [$derivedImpact = Impact::CRITICAL, $derivedUrgency = Urgency::CRITICAL],
        Priority::P2_HIGH     => [$derivedImpact = Impact::HIGH, $derivedUrgency = Urgency::HIGH],
        Priority::P3_MEDIUM   => [$derivedImpact = Impact::MEDIUM, $derivedUrgency = Urgency::MEDIUM],
        Priority::P4_LOW      => [$derivedImpact = Impact::LOW, $derivedUrgency = Urgency::LOW],
    };
}
$initialImpact  = $selectedTemplate?->defaultImpact ?? $derivedImpact;
$initialUrgency = $selectedTemplate?->defaultUrgency ?? $derivedUrgency;

// Titel, Anlass & Durchführungsplan vorbefüllen
$initialTitle = $selectedTemplate?->defaultTitlePrefix ?? ($prefilledProblem !== null ? ('Behebung ' . $prefilledProblem->problemNumber . ': ' . $prefilledProblem->title) : '');

$initialDescription = $selectedTemplate?->defaultDescriptionTemplate ?? '';
if ($initialDescription === '' && $prefilledProblem !== null) {
    $initialDescription = "Problem-Referenz: {$prefilledProblem->problemNumber} – {$prefilledProblem->title}\n\n"
        . "Ursachenanalyse (Root Cause):\n" . ($prefilledProblem->rootCause ?: 'Nicht näher spezifiziert') . "\n\n"
        . "Aktueller Workaround:\n" . ($prefilledProblem->workaround ?: 'Kein Workaround dokumentiert');
}

$initialImplPlan = $selectedTemplate?->defaultDescriptionTemplate ?? '';
if ($initialImplPlan === '' && $prefilledProblem !== null) {
    $initialImplPlan = "1. Beseitigung der identifizierten Ursache von {$prefilledProblem->problemNumber}:\n   "
        . ($prefilledProblem->rootCause ?: $prefilledProblem->description) . "\n\n"
        . "2. Verifikation und Funktionstest im Zielsystem.\n"
        . "3. Rückbau temporärer Workarounds.";
}
?>
<div class="card">
    <div class="card-header flex-between">
        <h2>Änderung planen (Change Request)</h2>
        <div style="display:flex;gap:0.5rem;">
            <a href="/changes/calendar" class="btn btn-outline btn-sm"><?= svg_icon('calendar') ?> Change-Kalender</a>
            <a href="/changes" class="btn btn-outline btn-sm">&larr; Zur Übersicht</a>
        </div>
    </div>

    <form method="post" action="/changes" enctype="multipart/form-data" class="form-stack" id="create-change-form">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <!-- 1. Optionale Change-Vorlage -->
        <fieldset class="schema-fieldset">
            <legend>Änderungsvorlage &amp; Klassifizierung</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="catalog_item_id">Änderungsvorlage (optional)</label>
                    <select id="catalog_item_id" name="catalog_item_id" class="form-control" data-searchable="true">
                        <option value="">– Individuelle Änderung (ohne Vorlage) –</option>
                        <?php foreach ($changeTemplates as $tpl): ?>
                            <option value="<?= e($tpl->id) ?>" <?= $selectedTemplate?->id === $tpl->id ? 'selected' : '' ?>>
                                <?= e($tpl->name) ?> (<?= e($tpl->category) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="change_category">Änderungsart (Change-Art) *</label>
                    <select id="change_category" name="change_category" class="form-control" required>
                        <?php foreach (ChangeCategory::cases() as $cc): ?>
                            <option value="<?= e($cc->value) ?>" <?= $initialCategory === $cc ? 'selected' : '' ?>>
                                <?= e($cc->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Notfallpatch Fast-Track Sektion -->
            <div id="emergency-fast-track-box" class="change-fast-track-box mt-sm mb-0"
                 style="<?= $initialCategory === ChangeCategory::EMERGENCY_PATCH ? 'display:block;' : 'display:none;' ?>">
                <label class="change-fast-track-label">
                    <input type="checkbox" id="is_emergency_fast_track" name="is_emergency_fast_track" value="1">
                    <span><?= svg_icon('zap') ?> Notfallpatch-Fast-Track (Sofort-Durchführung mit verkürzter Eil-/Nachtrags-Genehmigung)</span>
                </label>
                <div id="emergency-justification-group" class="form-group mt-sm mb-0" style="display:none;">
                    <label for="emergency_justification" class="text-danger">Notfallbegründung (Pflicht bei Fast-Track) *</label>
                    <textarea id="emergency_justification" name="emergency_justification" rows="2" class="form-control"
                              placeholder="Warum duldet das Einspielen keinen regulären CAB-Vorlauf (z. B. aktiv ausgenutzte Zero-Day-Schwachstelle, akuter Betriebsausfall)?"></textarea>
                </div>
            </div>
        </fieldset>

        <!-- 2. Stammdaten & Risiko -->
        <fieldset class="schema-fieldset">
            <legend>Titel, Anlass &amp; Risikobewertung</legend>
            <div class="form-group">
                <label for="title">Titel der Änderung *</label>
                <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                       value="<?= e($initialTitle) ?>"
                       placeholder="z. B. Sicherheits-Update Firewall-Cluster oder Rollout Office-Paket">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="category">Fachbereich / Kategorie *</label>
                    <input type="text" id="category" name="category" class="form-control" required
                           value="<?= e($selectedTemplate?->category ?? 'Infrastruktur & Betrieb') ?>">
                </div>

                <div class="form-group">
                    <label for="service_center_id">Service-Center *</label>
                    <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e($sc->id) ?>" <?= ($prefilledProblem !== null && $prefilledProblem->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="risk_level">Risikostufe *</label>
                    <select id="risk_level" name="risk_level" class="form-control" required>
                        <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                            <option value="<?= e($rl->value) ?>" <?= $initialRisk === $rl ? 'selected' : '' ?>>
                                <?= e($rl->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="impact">Auswirkung (Impact) *</label>
                    <select id="impact" name="impact" class="form-control" required>
                        <?php foreach ($impacts as $imp): ?>
                            <option value="<?= e($imp->value) ?>" <?= $initialImpact === $imp ? 'selected' : '' ?>>
                                <?= e($imp->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="urgency">Dringlichkeit (Urgency) *</label>
                    <select id="urgency" name="urgency" class="form-control" required>
                        <?php foreach ($urgencies as $urg): ?>
                            <option value="<?= e($urg->value) ?>" <?= $initialUrgency === $urg ? 'selected' : '' ?>>
                                <?= e($urg->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="description">Anlass &amp; fachliche Beschreibung *</label>
                <textarea id="description" name="description" rows="3" class="form-control" required
                          placeholder="Was wird warum geändert und welcher Nutzen bzw. welche Risikominimierung wird erzielt?"><?= e($initialDescription) ?></textarea>
            </div>
        </fieldset>

        <!-- 3. Entweder-Oder-Zielzuordnung: CMDB-Assets (1..n) ODER Ausbringungstyp -->
        <fieldset class="schema-fieldset">
            <legend>Zielzuordnung (Entweder Geräte / Systeme ODER Ausbringungstyp) *</legend>
            <div style="display:flex;gap:2rem;margin-bottom:1rem;flex-wrap:wrap;">
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="target_type" value="cmdb_assets" id="target_cmdb"
                           <?= $initialTargetType === ChangeTargetType::CMDB_ASSETS ? 'checked' : '' ?>>
                    <span><?= svg_icon('server') ?> Geräte / Systeme (CMDB, 1 bis n betroffen)</span>
                </label>

                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="target_type" value="deployment_type" id="target_deployment"
                           <?= $initialTargetType === ChangeTargetType::DEPLOYMENT_TYPE ? 'checked' : '' ?>>
                    <span><?= svg_icon('layers') ?> Ausbringungstyp (z. B. Softwareverteilung, GPO, Cloud)</span>
                </label>
            </div>

            <!-- Option A: 1..n CMDB-Assets -->
            <div id="target-section-cmdb" style="<?= $initialTargetType === ChangeTargetType::CMDB_ASSETS ? 'display:block;' : 'display:none;' ?>">
                <div class="form-group mb-0">
                    <label for="affected_ci_ids">Betroffene Geräte / Systeme (CMDB) auswählen *</label>
                    <select id="affected_ci_ids" name="affected_ci_ids[]" class="form-control" multiple data-searchable="true">
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?= e($asset->id) ?>" <?= in_array($asset->id, $prefilledAssetIds, true) ? 'selected' : '' ?>>
                                <?= e($asset->assetTag) ?> – <?= e($asset->name) ?> (<?= e($asset->type->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Option B: Verwaltbarer Ausbringungstyp -->
            <div id="target-section-deployment" style="<?= $initialTargetType === ChangeTargetType::DEPLOYMENT_TYPE ? 'display:block;' : 'display:none;' ?>">
                <div class="form-group mb-0">
                    <label for="deployment_type_id">Ausbringungstyp auswählen *</label>
                    <select id="deployment_type_id" name="deployment_type_id" class="form-control" data-searchable="true">
                        <option value="">– Bitte Ausbringungstyp wählen –</option>
                        <?php foreach ($deploymentTypes as $dt): ?>
                            <option value="<?= e($dt->id) ?>"
                                    data-risk="<?= e($dt->defaultRiskLevel->value) ?>"
                                    <?= $initialDepTypeId === $dt->id ? 'selected' : '' ?>>
                                <?= e($dt->name) ?> (Standard-Risiko: <?= e($dt->defaultRiskLevel->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </fieldset>

        <!-- 4. Dynamische Zusatzfelder aus der Change-Vorlage -->
        <fieldset class="schema-fieldset" id="change-custom-fields-section" style="display:none;">
            <legend>Vorlagenspezifische Zusatzangaben</legend>
            <div id="change-custom-fields-container" class="form-stack"></div>
        </fieldset>

        <!-- 5. Zeitfenster, Ausfallzeit & Live-Konfliktprüfung -->
        <fieldset class="schema-fieldset">
            <legend>Durchführungsfenster &amp; Ausfallzeit (UTC)</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="planned_start_at">Geplanter Beginn (UTC) *</label>
                    <input type="datetime-local" id="planned_start_at" name="planned_start_at" class="form-control" required
                           value="<?= e($defaultStart) ?>">
                </div>

                <div class="form-group">
                    <label for="planned_end_at">Geplantes Ende (UTC) *</label>
                    <input type="datetime-local" id="planned_end_at" name="planned_end_at" class="form-control" required
                           value="<?= e($defaultEnd) ?>">
                </div>
            </div>

            <!-- Live-Konfliktwarnung -->
            <div id="conflict-warning-banner" class="change-conflict-banner" style="display:none;">
                <div class="change-conflict-title">
                    <?= svg_icon('warning') ?>
                    <span>Termin- / Ressourcen-Überschneidung im Änderungskalender erkannt:</span>
                </div>
                <ul id="conflict-warning-list" class="change-conflict-list"></ul>
            </div>

            <div class="grid-two-col" style="align-items:center;">
                <div class="form-group mb-0">
                    <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;">
                        <input type="checkbox" id="requires_downtime" name="requires_downtime" value="1">
                        <span>Mit System- oder Dienst-Ausfallzeit (Downtime) verbunden</span>
                    </label>
                </div>

                <div class="form-group mb-0" id="downtime-minutes-group" style="display:none;">
                    <label for="estimated_downtime_minutes">Geschätzte Ausfalldauer (Minuten)</label>
                    <input type="number" id="estimated_downtime_minutes" name="estimated_downtime_minutes" class="form-control" min="0" max="43200" value="15">
                </div>
            </div>
        </fieldset>

        <!-- 6. Technische Pläne (Durchführung, Rollback, Test, Kommunikation) -->
        <fieldset class="schema-fieldset">
            <legend>Durchführungs-, Rückfall- &amp; Testplan</legend>
            <div class="form-group">
                <label for="implementation_plan">Durchführungsplan (Schritte) *</label>
                <textarea id="implementation_plan" name="implementation_plan" rows="3" class="form-control" required
                          placeholder="Schrittweise Beschreibung der technischen Durchführung..."><?= e($initialImplPlan) ?></textarea>
            </div>

            <div class="form-group">
                <label for="rollback_plan">Rückfallplan (Rollback- / Backout-Plan bei Fehlschlag) *</label>
                <textarea id="rollback_plan" name="rollback_plan" rows="3" class="form-control" required
                          placeholder="Wie wird bei unvorhergesehenen Problemen der stabile Ausgangszustand wiederhergestellt?"><?= e($selectedTemplate?->defaultRollbackTemplate ?? '') ?></textarea>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="test_plan">Test- &amp; Validierungsplan</label>
                    <textarea id="test_plan" name="test_plan" rows="2" class="form-control"
                              placeholder="Wie wird der Erfolg nach Abschluss verifiziert?"><?= e($selectedTemplate?->defaultTestPlanTemplate ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="communication_plan">Kommunikationsplan / Hinweis für Nutzer</label>
                    <textarea id="communication_plan" name="communication_plan" rows="2" class="form-control"
                              placeholder="Information für betroffene Anwender bzw. Status-Page..."></textarea>
                </div>
            </div>
        </fieldset>

        <!-- 7. Status-Page Wartungsfenster & Problem/KEDB-Kopplung -->
        <fieldset class="schema-fieldset">
            <legend>Wartungsfenster (Status-Page) &amp; Problem-Verknüpfung</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;margin-top:0.35rem;">
                        <input type="checkbox" name="publish_maintenance_window" value="1">
                        <span>Nach Freigabe automatisch als geplantes Wartungsfenster auf der Status-Page veröffentlichen</span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="monitored_service_id">Betroffener Status-Page-Dienst (optional)</label>
                    <select id="monitored_service_id" name="monitored_service_id" class="form-control" data-searchable="true">
                        <option value="">– Kein spezifischer Dienst –</option>
                        <?php foreach ($services as $svc): ?>
                            <option value="<?= e($svc->id) ?>"><?= e($svc->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="related_problem_ticket_id">Verknüpftes Problem-Ticket (optional)</label>
                    <select id="related_problem_ticket_id" name="related_problem_ticket_id" class="form-control" data-searchable="true">
                        <option value="">– Kein Problem-Ticket –</option>
                        <?php foreach ($problems as $pt): ?>
                            <option value="<?= e($pt->id) ?>" <?= ((isset($prefilledProblemId) && (int)$prefilledProblemId === $pt->id) || ($prefilledProblem !== null && $prefilledProblem->id === $pt->id)) ? 'selected' : '' ?>>
                                <?= e($pt->problemNumber) ?> – <?= e($pt->title) ?> (<?= e($pt->status->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="related_known_error_id">Verknüpfter Known Error (KEDB, optional)</label>
                    <select id="related_known_error_id" name="related_known_error_id" class="form-control" data-searchable="true">
                        <option value="">– Kein Known Error –</option>
                        <?php foreach ($knownErrors as $ke): ?>
                            <option value="<?= e($ke->id) ?>" <?= ($prefilledProblem !== null && $prefilledProblem->kedbArticleId === $ke->id) ? 'selected' : '' ?>>
                                <?= e($ke->kedbNumber) ?> – <?= e($ke->title) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="attachment">Dateianhang (z. B. Runbook, Architektur-Skizze, max. 10 MB)</label>
                <input type="file" id="attachment" name="attachment" class="form-control">
            </div>
        </fieldset>

        <div class="form-actions" style="display:flex;gap:0.75rem;">
            <button type="submit" class="btn btn-primary">Änderungsantrag (RFC) einreichen</button>
            <a href="/changes" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

