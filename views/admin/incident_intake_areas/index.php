<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IncidentIntakeArea> $areas
 * @var int $activeCount
 * @var int $maxActiveAreas
 * @var list<\App\Models\ServiceCenter> $firstLevelCenters
 * @var list<\App\Enums\CiType|\App\Models\CustomCiType> $ciTypes
 * @var list<string> $allowedIcons
 * @var bool $canManage
 * @var array<string, mixed> $areasPayload
 */
$csrfToken = \App\Core\Session::getCsrfToken();
$canManage = !empty($canManage);
$areasJson = (string) json_encode(
    $areasPayload ?? [],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
$ciTypeLabels = [];
foreach ($ciTypes as $ct) {
    $ciTypeLabels[$ct->value] = $ct->label();
}
?>
<div id="admin-intake-areas-root"
     data-admin-service-routing="intake-areas"
     data-intake-areas="<?= e($areasJson) ?>">
    <div class="page-toolbar">
        <div class="page-toolbar-left action-group">
            <span class="badge <?= $activeCount >= $maxActiveAreas ? 'badge-warning' : 'badge-info' ?>">
                <?= _e('admin.intake_areas.active_limit_badge', ['active' => $activeCount, 'max' => $maxActiveAreas]) ?>
            </span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/admin/templates?type=incident" class="btn btn-outline btn-sm">
                <?= svg_icon('file-text') ?> <?= _e('admin.intake_areas.btn_incident_templates') ?>
            </a>
            <?php if ($canManage): ?>
                <button type="button"
                        class="btn btn-primary btn-sm"
                        data-intake-area-create="true"
                        <?= $activeCount >= $maxActiveAreas ? 'title="' . _e('admin.intake_areas.max_limit_hint', ['max' => $maxActiveAreas]) . '"' : '' ?>>
                    <?= svg_icon('plus') ?> <?= _e('admin.intake_areas.btn_new') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_incident_intake_areas">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('admin.intake_areas.col_area') ?></th>
                        <th><?= _e('admin.intake_areas.col_ci_types') ?></th>
                        <th><?= _e('admin.intake_areas.col_default_sc') ?></th>
                        <th><?= _e('admin.intake_areas.col_templates') ?></th>
                        <th><?= _e('admin.intake_areas.col_sort') ?></th>
                        <th><?= _e('admin.intake_areas.col_status') ?></th>
                        <?php if ($canManage): ?>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($areas === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? '7' : '6' ?>" class="empty-cell">
                                <?= _e('admin.intake_areas.empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($areas as $area): ?>
                            <tr class="<?= !$area->isActive ? 'loc-row-inactive' : '' ?>">
                                <td>
                                    <div class="inline-cluster items-center gap-sm">
                                        <span class="loc-tree-icon"><?= svg_icon($area->icon) ?></span>
                                        <div>
                                            <div class="text-bold"><?= e($area->name) ?></div>
                                            <div class="text-mono text-muted text-xs"><?= e($area->slug) ?></div>
                                            <?php if ($area->description !== null): ?>
                                                <div class="text-muted text-xs"><?= e($area->description) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($area->ciTypes === []): ?>
                                        <span class="text-muted text-xs"><?= _e('admin.intake_areas.ci_types_all') ?></span>
                                    <?php else: ?>
                                        <div class="badge-list">
                                            <?php foreach ($area->ciTypes as $ctKey): ?>
                                                <span class="badge badge-neutral"><?= e($ciTypeLabels[$ctKey] ?? $ctKey) ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($area->defaultServiceCenterName !== null): ?>
                                        <span class="badge badge-info"><?= e($area->defaultServiceCenterName) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted text-xs"><?= _e('admin.intake_areas.default_sc_none') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $area->templateCount > 0 ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= (int) $area->templateCount ?>
                                    </span>
                                </td>
                                <td class="text-mono text-sm"><?= (int) $area->sortOrder ?></td>
                                <td>
                                    <?php if ($area->isActive): ?>
                                        <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('admin.common.inactive') ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="text-right cell-nowrap">
                                        <div class="table-actions">
                                            <button type="button"
                                                    class="btn btn-outline btn-xs"
                                                    data-intake-area-edit="<?= (int) $area->id ?>"
                                                    title="<?= _e('admin.common.edit') ?>">
                                                <?= svg_icon('edit') ?>
                                            </button>
                                            <form method="post" action="/admin/incident-intake-areas/<?= (int) $area->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit"
                                                        class="btn btn-outline btn-xs"
                                                        title="<?= $area->isActive ? _e('admin.common.deactivate') : _e('admin.common.activate') ?>">
                                                    <?= svg_icon('power') ?>
                                                </button>
                                            </form>
                                            <?php if ($area->templateCount === 0): ?>
                                                <form method="post" action="/admin/incident-intake-areas/<?= (int) $area->id ?>/delete" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit"
                                                            class="btn btn-outline btn-xs text-danger"
                                                            data-confirm="<?= _e('admin.intake_areas.confirm_delete', ['name' => $area->name]) ?>"
                                                            data-confirm-title="<?= _e('admin.intake_areas.confirm_delete_title') ?>"
                                                            data-confirm-type="danger"
                                                            data-confirm-btn="<?= _e('admin.common.delete') ?>"
                                                            title="<?= _e('admin.common.delete') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($areas);
        $tableFooterKey = 'admin_incident_intake_areas';
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </div>

    <?php if ($canManage): ?>
        <div id="modal-intake-area" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="intake-area-modal-title">
            <div class="app-modal-dialog">
                <div class="flex-between mb-lg">
                    <h3 id="intake-area-modal-title" class="mt-none mb-none"><?= _e('admin.intake_areas.modal_create_title') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-intake-area" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/incident-intake-areas" id="form-intake-area" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="ia_name"><?= _e('admin.intake_areas.field_name') ?></label>
                            <input type="text" id="ia_name" name="name" class="form-control" required minlength="2" maxlength="100"
                                   placeholder="<?= _e('admin.intake_areas.field_name_ph') ?>">
                        </div>

                        <div class="form-group mb-none">
                            <label for="ia_slug"><?= _e('admin.intake_areas.field_slug') ?></label>
                            <input type="text" id="ia_slug" name="slug" class="form-control text-mono" maxlength="60"
                                   pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                                   placeholder="<?= _e('admin.intake_areas.field_slug_ph') ?>">
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="ia_description"><?= _e('admin.intake_areas.field_description') ?></label>
                        <input type="text" id="ia_description" name="description" class="form-control" maxlength="255"
                               placeholder="<?= _e('admin.intake_areas.field_description_ph') ?>">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="ia_icon"><?= _e('admin.intake_areas.field_icon') ?></label>
                            <select id="ia_icon" name="icon" class="form-control">
                                <?php foreach ($allowedIcons as $iconKey): ?>
                                    <option value="<?= e($iconKey) ?>"><?= e($iconKey) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="ia_default_sc"><?= _e('admin.intake_areas.field_default_sc') ?></label>
                            <select id="ia_default_sc" name="default_service_center_id" class="form-control">
                                <option value=""><?= _e('admin.intake_areas.field_default_sc_none') ?></option>
                                <?php foreach ($firstLevelCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?> (<?= e($sc->supportLevel->shortLabel()) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label><?= _e('admin.intake_areas.field_ci_types') ?></label>
                        <div class="intake-ci-type-checks">
                            <?php foreach ($ciTypes as $ct): ?>
                                <label class="radio-inline-label">
                                    <input type="checkbox" name="ci_types[]" value="<?= e($ct->value) ?>" data-ia-ci-type="<?= e($ct->value) ?>">
                                    <span><?= e($ct->label()) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="form-hint text-muted"><?= _e('admin.intake_areas.field_ci_types_hint') ?></small>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="ia_sort_order"><?= _e('admin.intake_areas.field_sort_order') ?></label>
                            <input type="number" id="ia_sort_order" name="sort_order" class="form-control" min="0" max="99999" value="100">
                        </div>
                        <div class="form-group mb-none">
                            <label for="ia_is_active"><?= _e('admin.intake_areas.field_status') ?></label>
                            <select id="ia_is_active" name="is_active" class="form-control">
                                <option value="1"><?= _e('admin.common.active') ?></option>
                                <option value="0"><?= _e('admin.common.inactive') ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-intake-area"><?= _e('admin.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary"><?= _e('admin.common.save') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
