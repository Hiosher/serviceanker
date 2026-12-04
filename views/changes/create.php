<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * @var bool $isRequesterOnly
 * @var list<\App\Models\ChangeTemplate> $changeTemplates
 * @var \App\Models\ChangeTemplate|null $selectedTemplate
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var list<\App\Models\ConfigurationItem> $assets
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\Problem> $problems
 * @var int $prefilledProblemId
 * @var list<int> $prefilledAssetIds
 * @var int|null $prefilledTicketId
 * @var list<\App\Models\KnownError> $knownErrors
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 */

$defaultStart = (new DateTimeImmutable('+1 day 20:00', new DateTimeZone('UTC')))->format('Y-m-d\TH:i');
$defaultEnd   = (new DateTimeImmutable('+1 day 22:00', new DateTimeZone('UTC')))->format('Y-m-d\TH:i');
$defCat       = $selectedTemplate?->defaultChangeCategory ?? ChangeCategory::UPDATE;
$defTarget    = $selectedTemplate?->defaultTargetType ?? ChangeTargetType::CMDB_ASSETS;
$defRisk      = $selectedTemplate?->defaultRiskLevel ?? ChangeRiskLevel::MEDIUM;
$defImpact    = $selectedTemplate?->defaultImpact ?? Impact::MEDIUM;
$defUrgency   = $selectedTemplate?->defaultUrgency ?? Urgency::MEDIUM;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> Zurück zur Übersicht</a>
    </div>
</div>

<?php if ($isRequesterOnly && empty($changeTemplates)): ?>
    <div class="card">
        <div class="card-body">
            <p>Aktuell sind keine öffentlichen Change-Vorlagen für Endanwender freigegeben. Wende dich bitte an dein IT-Service-Center.</p>
        </div>
    </div>
<?php else: ?>
    <?php if (!empty($changeTemplates)): ?>
        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('file-text') ?> Änderungsvorlage auswählen</h3>
            </div>
            <div class="card-body">
                <form method="get" action="/changes/create" class="filter-bar">
                    <div class="form-group filter-field-search">
                        <label for="tpl_select">Vorlage</label>
                        <select id="tpl_select" name="template_id" class="form-control" data-submit-on-change="true">
                            <?php if (!$isRequesterOnly): ?>
                                <option value="">– Freie Änderung ohne Vorlage –</option>
                            <?php endif; ?>
                            <?php foreach ($changeTemplates as $tpl): ?>
                                <option value="<?= e($tpl->id) ?>" <?= ($selectedTemplate !== null && $selectedTemplate->id === $tpl->id) ? 'selected' : '' ?>>
                                    <?= e($tpl->name) ?> (<?= e($tpl->category) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="/changes" enctype="multipart/form-data">
        <?= \App\Core\Csrf::tokenField() ?>
        <?php if ($selectedTemplate !== null): ?>
            <input type="hidden" name="template_id" value="<?= e($selectedTemplate->id) ?>">
        <?php endif; ?>
        <?php if ($prefilledTicketId !== null): ?>
            <input type="hidden" name="initial_linked_ticket_id" value="<?= e($prefilledTicketId) ?>">
        <?php endif; ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('calendar') ?> Grunddaten &amp; Klassifizierung</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="chg_title">Titel der Änderung *</label>
                    <input type="text" id="chg_title" name="title" class="form-control" required maxlength="255"
                           placeholder="z. B. Sicherheitsupdate Mail-Relay-Cluster">
                </div>

                <div class="form-group">
                    <label for="chg_desc">Beschreibung &amp; Anlass *</label>
                    <textarea id="chg_desc" name="description" class="form-control" rows="4" required
                              placeholder="Was wird geändert und warum ist die Änderung notwendig?"></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_cat">Änderungsart (Change-Art)</label>
                        <select id="chg_cat" name="change_category" class="form-control">
                            <?php foreach (ChangeCategory::cases() as $cc): ?>
                                <option value="<?= e($cc->value) ?>" <?= $defCat === $cc ? 'selected' : '' ?>>
                                    <?= e($cc->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_risk">Risikostufe</label>
                        <select id="chg_risk" name="risk_level" class="form-control">
                            <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                                <option value="<?= e($rl->value) ?>" <?= $defRisk === $rl ? 'selected' : '' ?>>
                                    <?= e($rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_impact">Auswirkung (Impact)</label>
                        <select id="chg_impact" name="impact" class="form-control">
                            <?php foreach ($impacts as $imp): ?>
                                <option value="<?= e($imp->value) ?>" <?= $defImpact === $imp ? 'selected' : '' ?>>
                                    <?= e($imp->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_urgency">Dringlichkeit (Urgency)</label>
                        <select id="chg_urgency" name="urgency" class="form-control">
                            <?php foreach ($urgencies as $urg): ?>
                                <option value="<?= e($urg->value) ?>" <?= $defUrgency === $urg ? 'selected' : '' ?>>
                                    <?= e($urg->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if (!empty($serviceCenters)): ?>
                        <div class="form-group">
                            <label for="chg_sc">Zuständiges Service-Center</label>
                            <select id="chg_sc" name="service_center_id" class="form-control">
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('layers') ?> Zielzuordnung &amp; Zeitfenster</h3>
            </div>
            <div class="card-body">
                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_target_type">Zieltyp</label>
                        <select id="chg_target_type" name="target_type" class="form-control">
                            <?php foreach (ChangeTargetType::cases() as $tt): ?>
                                <option value="<?= e($tt->value) ?>" <?= $defTarget === $tt ? 'selected' : '' ?>>
                                    <?= e($tt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_dep_type">Ausbringungstyp (falls Zieltyp = Ausbringungstyp)</label>
                        <select id="chg_dep_type" name="deployment_type_id" class="form-control">
                            <option value="">– Bitte wählen –</option>
                            <?php foreach ($deploymentTypes as $dt): ?>
                                <option value="<?= e($dt->id) ?>" <?= ($selectedTemplate?->defaultDeploymentTypeId === $dt->id) ? 'selected' : '' ?>>
                                    <?= e($dt->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (!empty($assets)): ?>
                    <div class="form-group">
                        <label for="chg_assets">Betroffene CMDB-Assets (Mehrfachauswahl)</label>
                        <select id="chg_assets" name="affected_ci_ids[]" class="form-control" multiple size="5">
                            <?php foreach ($assets as $asset): ?>
                                <option value="<?= e($asset->id) ?>" <?= in_array($asset->id, $prefilledAssetIds, true) ? 'selected' : '' ?>>
                                    <?= e($asset->name) ?> (<?= e(($asset->assetTag !== null && $asset->assetTag !== '') ? $asset->assetTag : $asset->ciNumber) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_start">Geplanter Beginn (UTC) *</label>
                        <input type="datetime-local" id="chg_start" name="planned_start_at" class="form-control" value="<?= e($defaultStart) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="chg_end">Geplantes Ende (UTC) *</label>
                        <input type="datetime-local" id="chg_end" name="planned_end_at" class="form-control" value="<?= e($defaultEnd) ?>" required>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="requires_downtime" value="1">
                            Änderung verursacht eine geplante Ausfallzeit (Downtime)
                        </label>
                    </div>
                    <div class="form-group">
                        <label for="chg_downtime">Geschätzte Ausfalldauer (Minuten)</label>
                        <input type="number" id="chg_downtime" name="estimated_downtime_minutes" class="form-control" min="0" value="0">
                    </div>
                </div>

                <?php if (!$isRequesterOnly): ?>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_emergency_fast_track" value="1">
                                Notfallpatch (Fast-Track ohne vorherige CAB-Wartezeit)
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="chg_emerg_just">Begründung für Notfallpatch</label>
                            <input type="text" id="chg_emerg_just" name="emergency_justification" class="form-control"
                                   placeholder="Pflichtfeld bei aktiviertem Notfall-Fast-Track">
                        </div>
                    </div>

                    <?php if (!empty($services)): ?>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="publish_maintenance_window" value="1">
                                    Bei Freigabe automatisch als Wartungsfenster auf der Status-Page veröffentlichen
                                </label>
                            </div>
                            <div class="form-group">
                                <label for="chg_service">Betroffener Status-Page-Dienst</label>
                                <select id="chg_service" name="monitored_service_id" class="form-control">
                                    <option value="">– Keinen Dienst verknüpfen –</option>
                                    <?php foreach ($services as $svc): ?>
                                        <option value="<?= e($svc->id) ?>"><?= e($svc->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($problems) || !empty($knownErrors)): ?>
                        <div class="grid-2">
                            <?php if (!empty($problems)): ?>
                                <div class="form-group">
                                    <label for="chg_prob">Verknüpftes Problem</label>
                                    <select id="chg_prob" name="related_problem_id" class="form-control">
                                        <option value="">– Kein Problem –</option>
                                        <?php foreach ($problems as $prob): ?>
                                            <option value="<?= e($prob->id) ?>" <?= $prefilledProblemId === $prob->id ? 'selected' : '' ?>>
                                                <?= e($prob->problemNumber) ?> – <?= e($prob->title) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($knownErrors)): ?>
                                <div class="form-group">
                                    <label for="chg_ke">Verknüpfter bekannter Fehler (KEDB)</label>
                                    <select id="chg_ke" name="related_known_error_id" class="form-control">
                                        <option value="">– Kein Known Error –</option>
                                        <?php foreach ($knownErrors as $ke): ?>
                                            <option value="<?= e($ke->id) ?>"><?= e($ke->title) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('clipboard') ?> Durchführungs-, Rückfall- &amp; Testplan</h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="chg_impl">Durchführungsplan *</label>
                    <textarea id="chg_impl" name="implementation_plan" class="form-control" rows="4" required
                              placeholder="Schritt-für-Schritt-Plan für die Umsetzung…"></textarea>
                </div>

                <div class="form-group">
                    <label for="chg_rollback">Rückfallplan (Backout-Plan) *</label>
                    <textarea id="chg_rollback" name="rollback_plan" class="form-control" rows="3" required
                              placeholder="Wie wird im Fehlerfall der Ausgangszustand wiederhergestellt?"><?= e($selectedTemplate?->defaultRollbackTemplate ?? '') ?></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_test">Test- &amp; Validierungsplan</label>
                        <textarea id="chg_test" name="test_plan" class="form-control" rows="3"><?= e($selectedTemplate?->defaultTestPlanTemplate ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="chg_comm">Kommunikationsplan</label>
                        <textarea id="chg_comm" name="communication_plan" class="form-control" rows="3"
                                  placeholder="Welche Nutzergruppen werden wann informiert?"></textarea>
                    </div>
                </div>

                <?php if ($selectedTemplate !== null && !empty($selectedTemplate->formSchema)): ?>
                    <fieldset class="mt-md">
                        <legend>Zusatzfelder der Vorlage</legend>
                        <?php foreach ($selectedTemplate->formSchema as $field): ?>
                            <?php
                            $fName = (string) ($field['name'] ?? '');
                            $fLabel = (string) ($field['label'] ?? $fName);
                            $fType = (string) ($field['type'] ?? 'text');
                            $fReq = !empty($field['required']);
                            if ($fName === '') {
                                continue;
                            }
                            ?>
                            <div class="form-group">
                                <label for="cf_<?= e($fName) ?>"><?= e($fLabel) ?><?= $fReq ? ' *' : '' ?></label>
                                <?php if ($fType === 'select' && !empty($field['options']) && is_array($field['options'])): ?>
                                    <select id="cf_<?= e($fName) ?>" name="custom_fields[<?= e($fName) ?>]" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                        <?php foreach ($field['options'] as $opt): ?>
                                            <option value="<?= e((string) $opt) ?>"><?= e((string) $opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php elseif ($fType === 'checkbox'): ?>
                                    <div>
                                        <input type="checkbox" id="cf_<?= e($fName) ?>" name="custom_fields[<?= e($fName) ?>]" value="1" <?= $fReq ? 'required' : '' ?>>
                                        <span>Bestätigt</span>
                                    </div>
                                <?php else: ?>
                                    <input type="text" id="cf_<?= e($fName) ?>" name="custom_fields[<?= e($fName) ?>]" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>

                <div class="form-group">
                    <label for="chg_att">Optionaler Dateianhang (z. B. Rollout-Konzept, max. 15 MB)</label>
                    <input type="file" id="chg_att" name="attachment" class="form-control">
                </div>

                <div class="action-group mt-md">
                    <button type="submit" name="submit_action" value="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> Änderung einreichen
                    </button>
                    <button type="submit" name="submit_action" value="draft" class="btn btn-outline">
                        Als Entwurf speichern
                    </button>
                    <a href="/changes" class="btn btn-ghost">Abbrechen</a>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>
