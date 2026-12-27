<?php
declare(strict_types=1);

use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * @var \App\Models\ChangeRequest $change
 * @var bool $isRequesterOnly
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var list<\App\Models\ConfigurationItem> $assets
 * @var list<int> $linkedAssetIds
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 */

$startValue = $change->plannedStartAt->format('Y-m-d\TH:i');
$endValue   = $change->plannedEndAt->format('Y-m-d\TH:i');
$isDraft    = $change->changePhase === ChangePhase::DRAFT;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/changes/<?= e($change->id) ?>" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> <?= _e('changes.edit.btn_back_change') ?></a>
        <span class="badge badge-neutral"><?= e($change->changeNumber) ?></span>
        <span class="badge <?= e($change->changePhase->badgeClass()) ?>"><?= e($change->changePhase->label()) ?></span>
    </div>
</div>

<form method="post" action="/changes/<?= e($change->id) ?>/edit" id="create-change-form" data-exclude-change-id="<?= e($change->id) ?>">
    <?= \App\Core\Csrf::tokenField() ?>

    <div class="card mb-lg">
        <div class="card-header">
            <h3><?= svg_icon('edit') ?> <?= _e('changes.edit.section_basics') ?></h3>
        </div>
        <div class="card-body">
            <div class="form-group">
                <label for="chg_title"><?= _e('changes.create.field_title') ?></label>
                <input type="text" id="chg_title" name="title" class="form-control" required maxlength="255"
                       value="<?= e($change->title) ?>">
            </div>

            <div class="form-group">
                <label for="chg_desc"><?= _e('changes.create.field_description') ?></label>
                <textarea id="chg_desc" name="description" class="form-control" rows="4" required><?= e($change->description) ?></textarea>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label for="chg_cat"><?= _e('changes.create.field_category') ?></label>
                    <select id="chg_cat" name="change_category" class="form-control">
                        <?php foreach (ChangeCategory::cases() as $cc): ?>
                            <option value="<?= e($cc->value) ?>" <?= $change->changeCategory === $cc ? 'selected' : '' ?>>
                                <?= e($cc->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="chg_risk"><?= _e('changes.create.field_risk') ?></label>
                    <select id="chg_risk" name="risk_level" class="form-control">
                        <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                            <option value="<?= e($rl->value) ?>" <?= $change->riskLevel === $rl ? 'selected' : '' ?>>
                                <?= e($rl->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="chg_impact"><?= _e('changes.create.field_impact') ?></label>
                    <select id="chg_impact" name="impact" class="form-control">
                        <?php foreach ($impacts as $imp): ?>
                            <option value="<?= e($imp->value) ?>" <?= $change->impact === $imp ? 'selected' : '' ?>>
                                <?= e($imp->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="chg_urgency"><?= _e('changes.create.field_urgency') ?></label>
                    <select id="chg_urgency" name="urgency" class="form-control">
                        <?php foreach ($urgencies as $urg): ?>
                            <option value="<?= e($urg->value) ?>" <?= $change->urgency === $urg ? 'selected' : '' ?>>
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
                                <option value="<?= e($sc->id) ?>" <?= $change->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?>
                                </option>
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
                            <option value="<?= e($tt->value) ?>" <?= $change->targetType === $tt ? 'selected' : '' ?>>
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
                            <option value="<?= e($dt->id) ?>" <?= $change->deploymentTypeId === $dt->id ? 'selected' : '' ?>>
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
                            <option value="<?= e($asset->id) ?>" <?= in_array($asset->id, $linkedAssetIds, true) ? 'selected' : '' ?>>
                                <?= e($asset->name) ?> (<?= e(($asset->assetTag !== null && $asset->assetTag !== '') ? $asset->assetTag : $asset->ciNumber) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="grid-2">
                <div class="form-group">
                    <label for="chg_start"><?= _e('changes.create.field_planned_start') ?></label>
                    <input type="datetime-local" id="chg_start" name="planned_start_at" class="form-control" value="<?= e($startValue) ?>" required>
                </div>
                <div class="form-group">
                    <label for="chg_end"><?= _e('changes.create.field_planned_end') ?></label>
                    <input type="datetime-local" id="chg_end" name="planned_end_at" class="form-control" value="<?= e($endValue) ?>" required>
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
                        <input type="checkbox" id="chg_requires_downtime" name="requires_downtime" value="1" <?= $change->requiresDowntime ? 'checked' : '' ?>>
                        <?= _e('changes.create.field_requires_downtime') ?>
                    </label>
                </div>
                <div class="form-group" id="downtime-minutes-group">
                    <label for="chg_downtime"><?= _e('changes.create.field_downtime_minutes') ?></label>
                    <input type="number" id="chg_downtime" name="estimated_downtime_minutes" class="form-control" min="0" value="<?= (int) $change->estimatedDowntimeMinutes ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-lg">
        <div class="card-header">
            <h3><?= svg_icon('clipboard') ?> <?= _e('changes.create.section_plans') ?></h3>
        </div>
        <div class="card-body">
            <div class="form-group">
                <label for="chg_impl"><?= _e('changes.create.field_implementation_plan') ?></label>
                <textarea id="chg_impl" name="implementation_plan" class="form-control" rows="4" required><?= e($change->implementationPlan) ?></textarea>
            </div>

            <div class="form-group">
                <label for="chg_rollback"><?= _e('changes.create.field_rollback_plan') ?></label>
                <textarea id="chg_rollback" name="rollback_plan" class="form-control" rows="3" required><?= e($change->rollbackPlan) ?></textarea>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label for="chg_test"><?= _e('changes.create.field_test_plan') ?></label>
                    <textarea id="chg_test" name="test_plan" class="form-control" rows="3"><?= e($change->testPlan ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="chg_comm"><?= _e('changes.create.field_communication_plan') ?></label>
                    <textarea id="chg_comm" name="communication_plan" class="form-control" rows="3"><?= e($change->communicationPlan ?? '') ?></textarea>
                </div>
            </div>

            <div class="form-actions-end mt-md">
                <a href="/changes/<?= e($change->id) ?>" class="btn btn-ghost"><?= _e('changes.create.btn_cancel') ?></a>
                <?php if ($isDraft): ?>
                    <button type="submit" name="submit_action" value="save" class="btn btn-secondary">
                        <?= svg_icon('save') ?> <?= _e('changes.edit.btn_save_draft') ?>
                    </button>
                    <button type="submit" name="submit_action" value="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= _e('changes.edit.btn_save_and_submit') ?>
                    </button>
                <?php else: ?>
                    <button type="submit" name="submit_action" value="save" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= _e('changes.edit.btn_save') ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>
