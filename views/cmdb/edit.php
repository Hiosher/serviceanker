<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var list<\App\Models\OrgPosition> $positions
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 * @var array<string, \App\DTOs\CmdbNumberPreviewDto>|null $numberPreviews
 */
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
$numberPreviewsData = [];
if (!empty($numberPreviews)) {
    foreach ($numberPreviews as $k => $preview) {
        $numberPreviewsData[$k] = $preview->toArray();
    }
}
$ciAttributes = $ci->attributes ?? [];
$templatesJson = json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$numberPreviewsJson = json_encode($numberPreviewsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$attributesJson = json_encode($ciAttributes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$isAssetTagEmpty = $ci->assetTag === null || trim($ci->assetTag) === '';
$currentTypePreview = $numberPreviews[$ci->type->value] ?? null;
?>
<div class="mb-lg flex-between">
    <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.edit.btn_back_ci') ?></a>
</div>

<div class="card">
    <div class="card-header">
        <span class="badge badge-neutral text-mono"><?= e($ci->ciNumber) ?></span>
    </div>
    <div class="card-body">
        <form method="post"
              action="/cmdb/<?= (int) $ci->id ?>"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-access-control-form="true"
              data-original-ac-status="<?= e($ci->accessControlStatus->value) ?>"
              data-id-prefix="attr_"
              data-type-templates="<?= e((string) $templatesJson) ?>"
              data-number-previews="<?= e((string) $numberPreviewsJson) ?>"
              data-number-preview-url="/cmdb/number-preview"
              data-initial-attributes="<?= e((string) $attributesJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ci_number"><?= _e('cmdb.form.ci_number') ?></label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="name"><?= _e('cmdb.form.name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="asset_tag"><?= _e('cmdb.form.asset_tag_full') ?></label>
                    <input type="text"
                           id="asset_tag"
                           name="asset_tag"
                           class="form-control text-mono"
                           maxlength="60"
                           data-cmdb-edit-asset-input="true"
                           data-default-placeholder="<?= e(__('cmdb.form.asset_tag_ph')) ?>"
                           value="<?= e($ci->assetTag ?? '') ?>"
                           placeholder="<?= _e('cmdb.form.asset_tag_ph') ?>">
                    <?php if ($isAssetTagEmpty): ?>
                        <?php $showAssetGen = $currentTypePreview !== null && $currentTypePreview->assetTagHasPattern && $currentTypePreview->assetTagNext !== null; ?>
                        <div class="cmdb-edit-gen-toggle<?= $showAssetGen ? '' : ' is-hidden' ?>" data-cmdb-edit-asset-gen-wrap="true">
                            <label class="radio-inline-label">
                                <input type="checkbox"
                                       id="generate_asset_tag"
                                       name="generate_asset_tag"
                                       value="1"
                                       data-cmdb-edit-asset-gen-toggle="true">
                                <span data-cmdb-edit-asset-gen-label="true">
                                    <?= $showAssetGen
                                        ? _e('cmdb.edit.generate_asset_tag_on_save', ['preview' => (string) $currentTypePreview->assetTagNext])
                                        : _e('cmdb.edit.generate_asset_tag_on_save_plain') ?>
                                </span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-group mb-none">
                    <label for="barcode_data"><?= _e('cmdb.form.barcode') ?></label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>" placeholder="<?= _e('cmdb.form.barcode_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="type"><?= _e('cmdb.form.type') ?></label>
                    <select id="type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type->value === $t->value ? 'selected' : '' ?>>
                                <?= e($t->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="status"><?= _e('cmdb.form.status') ?></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>>
                                <?= e($s->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="access_control_status"><?= _e('cmdb.form.access_control_status') ?></label>
                    <select id="access_control_status" name="access_control_status" class="form-control" data-ac-status-select="true">
                        <?php foreach (($accessControlStatuses ?? \App\Enums\CiAccessControlStatus::cases()) as $acs): ?>
                            <option value="<?= e($acs->value) ?>" <?= $ci->accessControlStatus === $acs ? 'selected' : '' ?>>
                                <?= e($acs->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none is-hidden" data-ac-reason-group="true">
                    <label for="access_control_change_reason" data-ac-reason-label="true"><?= _e('cmdb.form.access_control_change_reason') ?></label>
                    <input type="text" id="access_control_change_reason" name="access_control_change_reason" class="form-control"
                           data-ac-reason-input="true"
                           placeholder="<?= _e('cmdb.form.access_control_change_reason_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ip_address"><?= _e('cmdb.form.ip_address') ?></label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>" placeholder="<?= _e('cmdb.form.ip_address_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="location_id"><?= _e('cmdb.form.location_structured') ?></label>
                    <?php $editLocations = $locations ?? []; ?>
                    <?php if ($editLocations !== [] || $ci->locationId !== null): ?>
                        <select id="location_id" name="location_id" class="form-control" data-searchable="true">
                            <option value=""><?= _e('cmdb.form.location_none') ?></option>
                            <?php $locFound = false; ?>
                            <?php foreach ($editLocations as $locOpt): ?>
                                <?php if ($ci->locationId === $locOpt->id) { $locFound = true; } ?>
                                <option value="<?= (int) $locOpt->id ?>" <?= $ci->locationId === $locOpt->id ? 'selected' : '' ?>>
                                    <?= e($locOpt->fullPath) ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if ($ci->locationId !== null && !$locFound && $ci->locationPath !== null): ?>
                                <option value="<?= (int) $ci->locationId ?>" selected><?= e($ci->locationPath) ?></option>
                            <?php endif; ?>
                        </select>
                        <?php if ($ci->locationId === null && $ci->location !== null && trim($ci->location) !== ''): ?>
                            <input type="hidden" name="location" value="<?= e($ci->location) ?>">
                            <small class="form-hint text-muted"><?= _e('cmdb.form.location_legacy_hint', ['value' => $ci->location]) ?></small>
                        <?php endif; ?>
                    <?php else: ?>
                        <input type="text" id="location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>" placeholder="<?= _e('cmdb.form.location_ph') ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="assigned_user_id"><?= _e('cmdb.form.assigned_user') ?></label>
                    <select id="assigned_user_id" name="assigned_user_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.assigned_user_none') ?></option>
                        <?php $assignedFound = false; ?>
                        <?php foreach (($activeUsers ?? []) as $uOpt): ?>
                            <?php if ($ci->assignedUserId === $uOpt->id) { $assignedFound = true; } ?>
                            <option value="<?= (int) $uOpt->id ?>" <?= $ci->assignedUserId === $uOpt->id ? 'selected' : '' ?>>
                                <?= e($uOpt->fullName()) ?><?= $uOpt->department ? ' (' . e($uOpt->department) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($ci->assignedUserId !== null && !$assignedFound && $ci->assignedUserName !== null): ?>
                            <option value="<?= (int) $ci->assignedUserId ?>" selected><?= e($ci->assignedUserName) ?></option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="assignment_note"><?= _e('cmdb.form.assignment_note') ?></label>
                    <input type="text" id="assignment_note" name="assignment_note" class="form-control" maxlength="500" placeholder="<?= _e('cmdb.form.assignment_note_ph') ?>">
                </div>
            </div>

            <?php $editServiceCenters = $serviceCenters ?? []; ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="first_level_service_center_id"><?= _e('cmdb.form.first_level_sc') ?></label>
                    <select id="first_level_service_center_id" name="first_level_service_center_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.sc_inherit_none') ?></option>
                        <?php foreach ($editServiceCenters as $scOpt): ?>
                            <option value="<?= (int) $scOpt->id ?>" <?= $ci->firstLevelServiceCenterId === $scOpt->id ? 'selected' : '' ?>>
                                <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="second_level_service_center_id"><?= _e('cmdb.form.second_level_sc') ?></label>
                    <select id="second_level_service_center_id" name="second_level_service_center_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.sc_inherit_none') ?></option>
                        <?php foreach ($editServiceCenters as $scOpt): ?>
                            <option value="<?= (int) $scOpt->id ?>" <?= $ci->secondLevelServiceCenterId === $scOpt->id ? 'selected' : '' ?>>
                                <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="incident_selectable"><?= _e('cmdb.form.incident_selectable') ?></label>
                <select id="incident_selectable" name="incident_selectable" class="form-control">
                    <option value="" <?= $ci->incidentSelectable === null ? 'selected' : '' ?>><?= _e('cmdb.form.incident_selectable_inherit') ?></option>
                    <option value="1" <?= $ci->incidentSelectable === true ? 'selected' : '' ?>><?= _e('cmdb.form.incident_selectable_yes') ?></option>
                    <option value="0" <?= $ci->incidentSelectable === false ? 'selected' : '' ?>><?= _e('cmdb.form.incident_selectable_no') ?></option>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="business_owner_position_id"><?= _e('cmdb.form.business_owner_org') ?></label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('cmdb.common.none_position') ?></option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>" <?= $ci->businessOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="technical_owner_position_id"><?= _e('cmdb.form.technical_owner_org') ?></label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->technicalOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="access_manager_position_id"><?= _e('cmdb.form.access_manager_org') ?></label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->accessManagerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> <?= _e('cmdb.form.type_attributes_heading') ?>
                </h4>
                <div id="type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="extra-attributes-details" data-cmdb-extra-details="true">
                <summary><?= _e('cmdb.form.extra_attributes_summary') ?></summary>
                <div class="form-group mt-lg mb-none">
                    <small class="text-muted"><?= _e('cmdb.form.extra_attributes_hint') ?></small>
                    <textarea id="attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="3" placeholder="<?= _e('cmdb.form.extra_attributes_ph') ?>"></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline"><?= _e('cmdb.common.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save_changes') ?></button>
            </div>
        </form>
    </div>
</div>
