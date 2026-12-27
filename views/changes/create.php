<?php
declare(strict_types=1);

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
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> <?= _e('changes.common.back_to_overview') ?></a>
    </div>
</div>

<?php if ($isRequesterOnly && empty($changeTemplates)): ?>
    <div class="card">
        <div class="card-body">
            <p><?= _e('changes.create.no_public_templates') ?></p>
        </div>
    </div>
<?php else: ?>
    <?php if (!empty($changeTemplates)): ?>
        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('file-text') ?> <?= _e('changes.create.section_template') ?></h3>
            </div>
            <div class="card-body">
                <form method="get" action="/changes/create" class="filter-bar">
                    <div class="form-group filter-field-search">
                        <label for="tpl_select"><?= _e('changes.create.field_template') ?></label>
                        <select id="tpl_select" name="template_id" class="form-control" data-submit-on-change="true">
                            <?php if (!$isRequesterOnly): ?>
                                <option value=""><?= _e('changes.create.template_none') ?></option>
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

    <form method="post" action="/changes" enctype="multipart/form-data" id="create-change-form">
        <?= \App\Core\Csrf::tokenField() ?>
        <?php if ($selectedTemplate !== null): ?>
            <input type="hidden" name="template_id" value="<?= e($selectedTemplate->id) ?>">
        <?php endif; ?>
        <?php if ($prefilledTicketId !== null): ?>
            <input type="hidden" name="initial_linked_ticket_id" value="<?= e($prefilledTicketId) ?>">
        <?php endif; ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h3><?= svg_icon('calendar') ?> <?= _e('changes.create.section_basics') ?></h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="chg_title"><?= _e('changes.create.field_title') ?></label>
                    <input type="text" id="chg_title" name="title" class="form-control" required maxlength="255"
                           placeholder="<?= _e('changes.create.field_title_ph') ?>">
                </div>

                <div class="form-group">
                    <label for="chg_desc"><?= _e('changes.create.field_description') ?></label>
                    <textarea id="chg_desc" name="description" class="form-control" rows="4" required
                              placeholder="<?= _e('changes.create.field_description_ph') ?>"></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_cat"><?= _e('changes.create.field_category') ?></label>
                        <select id="chg_cat" name="change_category" class="form-control">
                            <?php foreach (ChangeCategory::cases() as $cc): ?>
                                <option value="<?= e($cc->value) ?>" <?= $defCat === $cc ? 'selected' : '' ?>>
                                    <?= e($cc->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_risk"><?= _e('changes.create.field_risk') ?></label>
                        <select id="chg_risk" name="risk_level" class="form-control">
                            <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                                <option value="<?= e($rl->value) ?>" <?= $defRisk === $rl ? 'selected' : '' ?>>
                                    <?= e($rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_impact"><?= _e('changes.create.field_impact') ?></label>
                        <select id="chg_impact" name="impact" class="form-control">
                            <?php foreach ($impacts as $imp): ?>
                                <option value="<?= e($imp->value) ?>" <?= $defImpact === $imp ? 'selected' : '' ?>>
                                    <?= e($imp->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="chg_urgency"><?= _e('changes.create.field_urgency') ?></label>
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
                            <label for="chg_sc"><?= _e('changes.create.field_service_center') ?></label>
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
                <h3><?= svg_icon('layers') ?> <?= _e('changes.create.section_target_window') ?></h3>
            </div>
            <div class="card-body">
                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_target_type"><?= _e('changes.create.field_target_type') ?></label>
                        <select id="chg_target_type" name="target_type" class="form-control">
                            <?php foreach (ChangeTargetType::cases() as $tt): ?>
                                <option value="<?= e($tt->value) ?>" <?= $defTarget === $tt ? 'selected' : '' ?>>
                                    <?= e($tt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" id="target-section-deployment">
                        <label for="chg_dep_type"><?= _e('changes.create.field_deployment_type') ?></label>
                        <select id="chg_dep_type" name="deployment_type_id" class="form-control">
                            <option value=""><?= _e('changes.common.select_placeholder') ?></option>
                            <?php foreach ($deploymentTypes as $dt): ?>
                                <option value="<?= e($dt->id) ?>" <?= ($selectedTemplate?->defaultDeploymentTypeId === $dt->id) ? 'selected' : '' ?>>
                                    <?= e($dt->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (!empty($assets)): ?>
                    <div class="form-group" id="target-section-cmdb">
                        <label for="chg_assets"><?= _e('changes.create.field_assets') ?></label>
                        <select id="chg_assets" name="affected_ci_ids[]" class="form-control" multiple size="5" data-searchable="true">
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
                        <label for="chg_start"><?= _e('changes.create.field_planned_start') ?></label>
                        <input type="datetime-local" id="chg_start" name="planned_start_at" class="form-control" value="<?= e($defaultStart) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="chg_end"><?= _e('changes.create.field_planned_end') ?></label>
                        <input type="datetime-local" id="chg_end" name="planned_end_at" class="form-control" value="<?= e($defaultEnd) ?>" required>
                    </div>
                </div>

                <div id="conflict-warning-banner" class="alert alert-warning mb-md is-hidden" role="alert">
                    <div>
                        <strong><?= svg_icon('alert-triangle') ?> <?= _e('changes.create.conflict_warning_title') ?></strong>
                        <ul id="conflict-warning-list" class="mb-none mt-xs"></ul>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label>
                            <input type="checkbox" id="chg_requires_downtime" name="requires_downtime" value="1">
                            <?= _e('changes.create.field_requires_downtime') ?>
                        </label>
                    </div>
                    <div class="form-group" id="downtime-minutes-group">
                        <label for="chg_downtime"><?= _e('changes.create.field_downtime_minutes') ?></label>
                        <input type="number" id="chg_downtime" name="estimated_downtime_minutes" class="form-control" min="0" value="0">
                    </div>
                </div>

                <?php if (!$isRequesterOnly): ?>
                    <?php $canUseEmergencyFastTrack = \App\Core\Session::hasPermission('change.approve_emergency') || \App\Core\Session::hasPermission('change.edit') || \App\Core\Session::hasPermission('change.manage'); ?>
                    <?php if ($canUseEmergencyFastTrack): ?>
                    <div class="grid-2" id="emergency-fast-track-box">
                        <div class="form-group">
                            <label>
                                <input type="checkbox" id="chg_emergency_fast_track" name="is_emergency_fast_track" value="1">
                                <?= _e('changes.create.field_emergency_fast_track') ?>
                            </label>
                        </div>
                        <div class="form-group" id="emergency-justification-group">
                            <label for="chg_emerg_just"><?= _e('changes.create.field_emergency_justification') ?></label>
                            <input type="text" id="chg_emerg_just" name="emergency_justification" class="form-control"
                                   placeholder="<?= _e('changes.create.field_emergency_justification_ph') ?>">
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($services)): ?>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="publish_maintenance_window" value="1">
                                    <?= _e('changes.create.field_publish_maintenance') ?>
                                </label>
                            </div>
                            <div class="form-group">
                                <label for="chg_service"><?= _e('changes.create.field_monitored_service') ?></label>
                                <select id="chg_service" name="monitored_service_id" class="form-control">
                                    <option value=""><?= _e('changes.create.service_none') ?></option>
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
                                    <label for="chg_prob"><?= _e('changes.create.field_related_problem') ?></label>
                                    <select id="chg_prob" name="related_problem_id" class="form-control">
                                        <option value=""><?= _e('changes.create.problem_none') ?></option>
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
                                    <label for="chg_ke"><?= _e('changes.create.field_related_known_error') ?></label>
                                    <select id="chg_ke" name="related_known_error_id" class="form-control">
                                        <option value=""><?= _e('changes.create.known_error_none') ?></option>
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
                <h3><?= svg_icon('clipboard') ?> <?= _e('changes.create.section_plans') ?></h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="chg_impl"><?= _e('changes.create.field_implementation_plan') ?></label>
                    <textarea id="chg_impl" name="implementation_plan" class="form-control" rows="4" required
                              placeholder="<?= _e('changes.create.field_implementation_plan_ph') ?>"></textarea>
                </div>

                <div class="form-group">
                    <label for="chg_rollback"><?= _e('changes.create.field_rollback_plan') ?></label>
                    <textarea id="chg_rollback" name="rollback_plan" class="form-control" rows="3" required
                              placeholder="<?= _e('changes.create.field_rollback_plan_ph') ?>"><?= e($selectedTemplate?->defaultRollbackTemplate ?? '') ?></textarea>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="chg_test"><?= _e('changes.create.field_test_plan') ?></label>
                        <textarea id="chg_test" name="test_plan" class="form-control" rows="3"><?= e($selectedTemplate?->defaultTestPlanTemplate ?? '') ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="chg_comm"><?= _e('changes.create.field_communication_plan') ?></label>
                        <textarea id="chg_comm" name="communication_plan" class="form-control" rows="3"
                                  placeholder="<?= _e('changes.create.field_communication_plan_ph') ?>"></textarea>
                    </div>
                </div>

                <?php if ($selectedTemplate !== null && !empty($selectedTemplate->formSchema)): ?>
                    <fieldset class="mt-md">
                        <legend><?= _e('changes.common.template_custom_fields') ?></legend>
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
                                        <span><?= _e('changes.create.custom_field_confirmed') ?></span>
                                    </div>
                                <?php else: ?>
                                    <input type="text" id="cf_<?= e($fName) ?>" name="custom_fields[<?= e($fName) ?>]" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>

                <div class="form-group">
                    <label for="chg_att"><?= _e('changes.create.field_attachment') ?></label>
                    <input type="file" id="chg_att" name="attachment" class="form-control">
                </div>

                <div class="action-group mt-md">
                    <button type="submit" name="submit_action" value="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= _e('changes.create.btn_submit') ?>
                    </button>
                    <button type="submit" name="submit_action" value="draft" class="btn btn-outline">
                        <?= _e('changes.create.btn_save_draft') ?>
                    </button>
                    <a href="/changes" class="btn btn-ghost"><?= _e('changes.create.btn_cancel') ?></a>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>
