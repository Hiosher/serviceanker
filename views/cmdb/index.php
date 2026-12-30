<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var string $selectedType
 * @var string $selectedStatus
 * @var string $search
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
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
$templatesJson = json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$numberPreviewsJson = json_encode($numberPreviewsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($cis)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.baseline_manage')): ?>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_baselines') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.drift_view') || \App\Core\Session::hasPermission('cmdb.drift_manage')): ?>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_drifts') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.policy_manage')): ?>
            <a href="/cmdb/health" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_health') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('location.view') || \App\Core\Session::hasPermission('location.manage')): ?>
            <a href="/locations" class="btn btn-outline btn-sm"><?= svg_icon('building') ?> <?= _e('locations.nav_label') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.manage')): ?>
            <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_templates') ?></a>
            <a href="/admin/cmdb/api-keys" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_api_keys') ?></a>
        <?php endif; ?>
        <?php if (!is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'))): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-ci">
                <?= svg_icon('plus') ?> <?= _e('cmdb.index.btn_new_ci') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/cmdb" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="filter-q"><?= _e('cmdb.common.label_search') ?></label>
            <input type="text" id="filter-q" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="<?= _e('cmdb.index.filter_search_ph') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter-type"><?= _e('cmdb.index.filter_type_label') ?></label>
            <select id="filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.common.label_all_types') ?></option>
                <?php foreach ($ciTypes as $t): ?>
                    <option value="<?= e($t->value) ?>" <?= $selectedType === $t->value ? 'selected' : '' ?>>
                        <?= e($t->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('cmdb.common.label_status') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.common.label_all_statuses') ?></option>
                <?php foreach ($ciStatuses as $s): ?>
                    <option value="<?= e($s->value) ?>" <?= $selectedStatus === $s->value ? 'selected' : '' ?>>
                        <?= e($s->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php
        $selectedLocationId = $selectedLocationId ?? null;
        $selectedAssignment = $selectedAssignment ?? '';
        $locationsList = $locations ?? [];
        $activeUsersList = $activeUsers ?? [];
        ?>
        <?php if ($locationsList !== []): ?>
            <div class="form-group filter-field">
                <label for="filter-location"><?= _e('cmdb.index.filter_location_label') ?></label>
                <select id="filter-location" name="location_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.index.filter_location_all') ?></option>
                    <?php foreach ($locationsList as $locOpt): ?>
                        <option value="<?= (int) $locOpt->id ?>" <?= $selectedLocationId === $locOpt->id ? 'selected' : '' ?>>
                            <?= e($locOpt->fullPath) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group filter-field">
            <label for="filter-assignment"><?= _e('cmdb.index.filter_assignment_label') ?></label>
            <select id="filter-assignment" name="assignment" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.index.filter_assignment_all') ?></option>
                <option value="assigned" <?= $selectedAssignment === 'assigned' ? 'selected' : '' ?>><?= _e('cmdb.index.filter_assignment_assigned') ?></option>
                <option value="unassigned" <?= $selectedAssignment === 'unassigned' ? 'selected' : '' ?>><?= _e('cmdb.index.filter_assignment_unassigned') ?></option>
                <?php foreach ($activeUsersList as $uOpt): ?>
                    <?php $uVal = 'user:' . (int) $uOpt->id; ?>
                    <option value="<?= e($uVal) ?>" <?= $selectedAssignment === $uVal ? 'selected' : '' ?>>
                        <?= e($uOpt->fullName()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
            <?php if ($selectedType !== '' || $selectedStatus !== '' || $search !== '' || $selectedLocationId !== null || $selectedAssignment !== ''): ?>
                <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.index.col_number') ?></th>
                    <th><?= _e('cmdb.index.col_asset_tag') ?></th>
                    <th><?= _e('cmdb.index.col_name') ?></th>
                    <th><?= _e('cmdb.index.col_type') ?></th>
                    <th><?= _e('cmdb.index.col_status') ?></th>
                    <th><?= _e('cmdb.index.col_assigned_user') ?></th>
                    <th><?= _e('cmdb.index.col_business_owner') ?></th>
                    <th><?= _e('cmdb.index.col_technical_owner') ?></th>
                    <th><?= _e('cmdb.index.col_access_manager') ?></th>
                    <th><?= _e('cmdb.index.col_ip_address') ?></th>
                    <th><?= _e('cmdb.index.col_location') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cis)): ?>
                    <tr>
                        <td colspan="12" class="empty-cell"><?= _e('cmdb.index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cis as $ci): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $ci->id ?>" class="text-bold text-mono">
                                    <?= e($ci->ciNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($ci->assetTag): ?>
                                    <span class="badge badge-neutral text-mono"><?= e($ci->assetTag) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ci->name) ?></td>
                            <td>
                                <span><?= $ci->type->svg() ?></span>
                                <small class="text-muted"><?= e($ci->type->label()) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                    <?= e($ci->status->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($ci->assignedUserName !== null): ?>
                                    <span class="badge badge-info"><?= svg_icon('user-check') ?> <?= e($ci->assignedUserName) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ci->getFachverantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getBerechtigungsmanagerLabel()) ?></td>
                            <td><code><?= e($ci->ipAddress ?? '–') ?></code></td>
                            <td><?= e($ci->displayLocation() ?? '–') ?></td>
                            <td class="text-right cell-nowrap">
                                <div class="action-group">
                                    <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                                    <?php if (!is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'))): ?>
                                        <a href="/cmdb/<?= (int) $ci->id ?>/edit" class="btn btn-outline btn-xs" title="<?= _e('cmdb.common.btn_edit') ?>"><?= svg_icon('edit') ?></a>
                                    <?php endif; ?>
                                    <?php if (\App\Core\Session::hasPermission('cmdb.view')): ?>
                                        <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-xs" title="<?= _e('cmdb.common.btn_print_label') ?>"><?= svg_icon('tag') ?></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($cis); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<div id="modal-create-ci" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.index.modal_create_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-ci" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post"
              action="/cmdb"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-id-prefix="create_attr_"
              data-compact="true"
              data-type-templates="<?= e((string) $templatesJson) ?>"
              data-number-previews="<?= e((string) $numberPreviewsJson) ?>"
              data-number-preview-url="/cmdb/number-preview">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="type"><?= _e('cmdb.form.type') ?></label>
                    <select id="type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>"><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="status"><?= _e('cmdb.form.status') ?></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>"><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ci_number" data-cmdb-ci-number-label="true"><?= _e('cmdb.form.ci_number') ?></label>
                    <input type="text"
                           id="ci_number"
                           name="ci_number"
                           class="form-control text-mono"
                           maxlength="32"
                           data-cmdb-ci-number-input="true"
                           data-default-placeholder="<?= e(__('cmdb.form.ci_number_ph')) ?>"
                           placeholder="<?= _e('cmdb.form.ci_number_ph') ?>">
                    <small class="form-hint text-muted is-hidden" data-cmdb-ci-number-hint="true"></small>
                </div>
                <div class="form-group mb-none">
                    <label for="name"><?= _e('cmdb.form.name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="<?= _e('cmdb.form.name_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="asset_tag" data-cmdb-asset-tag-label="true"><?= _e('cmdb.form.asset_tag') ?></label>
                    <input type="text"
                           id="asset_tag"
                           name="asset_tag"
                           class="form-control text-mono"
                           maxlength="60"
                           data-cmdb-asset-tag-input="true"
                           data-default-placeholder="<?= e(__('cmdb.form.asset_tag_ph')) ?>"
                           placeholder="<?= _e('cmdb.form.asset_tag_ph') ?>">
                    <small class="form-hint text-muted is-hidden" data-cmdb-asset-tag-hint="true"></small>
                </div>
                <div class="form-group mb-none">
                    <label for="barcode_data"><?= _e('cmdb.form.barcode') ?></label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" placeholder="<?= _e('cmdb.form.barcode_ph') ?>">
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="create_access_control_status"><?= _e('cmdb.form.access_control_status') ?></label>
                <select id="create_access_control_status" name="access_control_status" class="form-control">
                    <?php foreach (($accessControlStatuses ?? \App\Enums\CiAccessControlStatus::cases()) as $acs): ?>
                        <option value="<?= e($acs->value) ?>" <?= $acs === \App\Enums\CiAccessControlStatus::UNKNOWN ? 'selected' : '' ?>>
                            <?= e($acs->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ip_address"><?= _e('cmdb.form.ip_address') ?></label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" placeholder="<?= _e('cmdb.form.ip_address_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="create_location_id"><?= _e('cmdb.form.location_structured') ?></label>
                    <?php if ($locationsList !== []): ?>
                        <select id="create_location_id" name="location_id" class="form-control" data-searchable="true">
                            <option value=""><?= _e('cmdb.form.location_none') ?></option>
                            <?php foreach ($locationsList as $locOpt): ?>
                                <option value="<?= (int) $locOpt->id ?>"><?= e($locOpt->fullPath) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" id="location" name="location" class="form-control" placeholder="<?= _e('cmdb.form.location_ph') ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="create_assigned_user_id"><?= _e('cmdb.form.assigned_user') ?></label>
                    <select id="create_assigned_user_id" name="assigned_user_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.assigned_user_none') ?></option>
                        <?php foreach ($activeUsersList as $uOpt): ?>
                            <option value="<?= (int) $uOpt->id ?>">
                                <?= e($uOpt->fullName()) ?><?= $uOpt->department ? ' (' . e($uOpt->department) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="create_assignment_note"><?= _e('cmdb.form.assignment_note') ?></label>
                    <input type="text" id="create_assignment_note" name="assignment_note" class="form-control" maxlength="500" placeholder="<?= _e('cmdb.form.assignment_note_ph') ?>">
                </div>
            </div>

            <?php $createServiceCenters = $serviceCenters ?? []; ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="create_first_level_sc_id"><?= _e('cmdb.form.first_level_sc') ?></label>
                    <select id="create_first_level_sc_id" name="first_level_service_center_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.sc_inherit_none') ?></option>
                        <?php foreach ($createServiceCenters as $scOpt): ?>
                            <option value="<?= (int) $scOpt->id ?>">
                                <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="create_second_level_sc_id"><?= _e('cmdb.form.second_level_sc') ?></label>
                    <select id="create_second_level_sc_id" name="second_level_service_center_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.form.sc_inherit_none') ?></option>
                        <?php foreach ($createServiceCenters as $scOpt): ?>
                            <option value="<?= (int) $scOpt->id ?>">
                                <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="create_incident_selectable"><?= _e('cmdb.form.incident_selectable') ?></label>
                <select id="create_incident_selectable" name="incident_selectable" class="form-control">
                    <option value="" selected><?= _e('cmdb.form.incident_selectable_inherit') ?></option>
                    <option value="1"><?= _e('cmdb.form.incident_selectable_yes') ?></option>
                    <option value="0"><?= _e('cmdb.form.incident_selectable_no') ?></option>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="business_owner_position_id"><?= _e('cmdb.form.business_owner_org') ?></label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control">
                    <option value=""><?= _e('cmdb.common.none_position') ?></option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>">
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="technical_owner_position_id"><?= _e('cmdb.form.technical_owner') ?></label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="access_manager_position_id"><?= _e('cmdb.form.access_manager') ?></label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="create-type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> <?= _e('cmdb.form.type_attributes_heading') ?>
                </h4>
                <div id="create-type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="create-extra-attributes-details" data-cmdb-extra-details="true">
                <summary><?= _e('cmdb.form.extra_attributes_summary') ?></summary>
                <div class="form-group mt-lg mb-none">
                    <textarea id="attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="2" placeholder="<?= _e('cmdb.form.extra_attributes_ph') ?>"></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-ci"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
