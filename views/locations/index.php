<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\Location> $locations
 * @var \App\DTOs\PaginationDto|null $pagination
 * @var list<\App\Models\Location> $allLocations
 * @var list<\App\Models\Location> $activeLocations
 * @var list<\App\Models\Location> $siteOptions
 * @var list<\App\Models\Location> $buildingOptions
 * @var list<\App\Enums\LocationType> $locationTypes
 * @var bool $canManage
 * @var array<string, int> $stats
 * @var array{q: string, site_id: ?int, building_id: ?int, type: string, status: string} $filters
 */

$canManage = !empty($canManage);
$siteOptions = $siteOptions ?? [];
$buildingOptions = $buildingOptions ?? [];
$filters = array_merge(
    ['q' => '', 'site_id' => null, 'building_id' => null, 'type' => '', 'status' => ''],
    $filters ?? []
);
$hasActiveFilter = $filters['q'] !== ''
    || $filters['site_id'] !== null
    || $filters['building_id'] !== null
    || $filters['type'] !== ''
    || $filters['status'] !== '';
$baseDepth = $filters['building_id'] !== null ? 1 : 0;

$parentCandidatesJson = json_encode(
    array_values(array_map(
        static fn(\App\Models\Location $l): array => [
            'id'        => $l->id,
            'type'      => $l->type->value,
            'name'      => $l->name,
            'full_path' => $l->fullPath,
            'is_active' => $l->isActive,
        ],
        $allLocations
    )),
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
);
?>
<div id="locations-root"
     data-locations-root="true"
     data-location-nodes="<?= e($parentCandidatesJson ?: '[]') ?>">

    <div class="page-toolbar">
        <div class="page-toolbar-left action-group">
            <span class="badge badge-neutral"><?= _e('locations.stats.total', ['count' => (int) ($stats['total'] ?? count($allLocations))]) ?></span>
            <span class="badge badge-primary"><?= _e('locations.stats.sites', ['count' => (int) ($stats['sites'] ?? 0)]) ?></span>
            <span class="badge badge-info"><?= _e('locations.stats.buildings', ['count' => (int) ($stats['buildings'] ?? 0)]) ?></span>
            <span class="badge badge-neutral"><?= _e('locations.stats.floors', ['count' => (int) ($stats['floors'] ?? 0)]) ?></span>
            <span class="badge badge-success"><?= _e('locations.stats.rooms', ['count' => (int) ($stats['rooms'] ?? 0)]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                <a href="/cmdb" class="btn btn-outline btn-sm"><?= svg_icon('server') ?> <?= _e('locations.btn_open_cmdb') ?></a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <button type="button"
                        class="btn btn-primary btn-sm"
                        data-location-create="true"
                        data-default-type="site"
                        data-parent-id="">
                    <?= svg_icon('plus') ?> <?= _e('locations.btn_new_site') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/locations" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>

            <div class="form-group filter-field-search">
                <label for="loc-filter-q"><?= _e('locations.filter.search_label') ?></label>
                <input type="text"
                       id="loc-filter-q"
                       name="q"
                       value="<?= e($filters['q']) ?>"
                       class="form-control form-control-sm"
                       placeholder="<?= _e('locations.filter.search_ph') ?>">
            </div>

            <?php if ($siteOptions !== []): ?>
                <div class="form-group filter-field">
                    <label for="loc-filter-site"><?= _e('locations.filter.site_label') ?></label>
                    <select id="loc-filter-site" name="site_id" class="form-control form-control-sm" data-submit-on-change="true">
                        <option value=""><?= _e('locations.filter.all_sites') ?></option>
                        <?php foreach ($siteOptions as $siteOpt): ?>
                            <option value="<?= (int) $siteOpt->id ?>" <?= $filters['site_id'] === $siteOpt->id ? 'selected' : '' ?>>
                                <?= e($siteOpt->name) ?><?= $siteOpt->code !== null ? ' (' . e($siteOpt->code) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($buildingOptions !== []): ?>
                <div class="form-group filter-field">
                    <label for="loc-filter-building"><?= _e('locations.filter.building_label') ?></label>
                    <select id="loc-filter-building" name="building_id" class="form-control form-control-sm" data-submit-on-change="true">
                        <option value=""><?= _e('locations.filter.all_buildings') ?></option>
                        <?php foreach ($buildingOptions as $bldOpt): ?>
                            <option value="<?= (int) $bldOpt->id ?>" <?= $filters['building_id'] === $bldOpt->id ? 'selected' : '' ?>>
                                <?= e($filters['site_id'] !== null ? $bldOpt->name : $bldOpt->fullPath) ?><?= $bldOpt->code !== null ? ' (' . e($bldOpt->code) . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group filter-field">
                <label for="loc-filter-type"><?= _e('locations.filter.type_label') ?></label>
                <select id="loc-filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('locations.filter.all_types') ?></option>
                    <?php foreach ($locationTypes as $lt): ?>
                        <option value="<?= e($lt->value) ?>" <?= $filters['type'] === $lt->value ? 'selected' : '' ?>>
                            <?= e($lt->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="loc-filter-status"><?= _e('locations.filter.status_label') ?></label>
                <select id="loc-filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('locations.filter.all_statuses') ?></option>
                    <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>><?= _e('locations.status.active') ?></option>
                    <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>><?= _e('locations.status.inactive') ?></option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('locations.filter.btn_apply') ?></button>
                <?php if ($hasActiveFilter): ?>
                    <a href="/locations" class="btn btn-outline btn-sm"><?= _e('locations.filter.btn_reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null, true, 56) ?> data-fs-title="<?= _e('locations.page_title') ?>">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('locations.table.col_name') ?></th>
                        <th><?= _e('locations.table.col_type') ?></th>
                        <th><?= _e('locations.table.col_code') ?></th>
                        <th><?= _e('locations.table.col_usage') ?></th>
                        <th><?= _e('locations.table.col_status') ?></th>
                        <?php if ($canManage): ?>
                            <th class="text-right"><?= _e('locations.table.col_actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($locations === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? '6' : '5' ?>" class="empty-cell">
                                <?= $hasActiveFilter ? _e('locations.table.empty_filtered') : _e('locations.table.empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($locations as $loc): ?>
                            <?php
                            $depthClass = 'loc-depth-' . min(3, max(0, $loc->depth - $baseDepth));
                            $canDelete = $loc->childCount === 0 && $loc->ciCount === 0 && $loc->userCount === 0;
                            $defaultChildType = $loc->type->defaultChildType();
                            ?>
                            <tr class="<?= !$loc->isActive ? 'loc-row-inactive' : '' ?>">
                                <td>
                                    <div class="loc-tree-cell <?= e($depthClass) ?>">
                                        <span class="loc-tree-icon"><?= svg_icon($loc->type->iconKey()) ?></span>
                                        <div>
                                            <div class="text-bold"><?= e($loc->name) ?></div>
                                            <?php if ($loc->depth > 0): ?>
                                                <div class="text-muted text-xs"><?= e($loc->fullPath) ?></div>
                                            <?php endif; ?>
                                            <?php if ($loc->description !== null): ?>
                                                <div class="text-muted text-xs"><?= e($loc->description) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= e($loc->type->badgeClass()) ?>">
                                        <?= e($loc->type->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($loc->code !== null): ?>
                                        <span class="badge badge-neutral text-mono"><?= e($loc->code) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="badge-list">
                                        <?php if ($loc->ciCount > 0): ?>
                                            <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                                                <a href="/cmdb?location_id=<?= (int) $loc->id ?>" class="badge badge-info">
                                                    <?= _e('locations.table.usage_cis', ['count' => $loc->ciCount]) ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="badge badge-info"><?= _e('locations.table.usage_cis', ['count' => $loc->ciCount]) ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($loc->userCount > 0): ?>
                                            <span class="badge badge-neutral"><?= _e('locations.table.usage_users', ['count' => $loc->userCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($loc->childCount > 0): ?>
                                            <span class="badge badge-neutral"><?= _e('locations.table.usage_children', ['count' => $loc->childCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($loc->ciCount === 0 && $loc->userCount === 0 && $loc->childCount === 0): ?>
                                            <span class="text-muted text-xs"><?= _e('locations.table.usage_none') ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($loc->isActive): ?>
                                        <span class="badge badge-success"><?= _e('locations.status.active') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('locations.status.inactive') ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="text-right cell-nowrap">
                                        <div class="table-actions">
                                            <?php if ($loc->isActive && $defaultChildType !== null): ?>
                                                <button type="button"
                                                        class="btn btn-outline btn-xs"
                                                        data-location-create="true"
                                                        data-default-type="<?= e($defaultChildType->value) ?>"
                                                        data-parent-id="<?= (int) $loc->id ?>"
                                                        title="<?= _e('locations.table.btn_add_child_title', ['type' => $defaultChildType->label()]) ?>">
                                                    <?= svg_icon('plus') ?> <?= e($defaultChildType->label()) ?>
                                                </button>
                                            <?php endif; ?>
                                            <button type="button"
                                                    class="btn btn-outline btn-xs"
                                                    data-location-edit="true"
                                                    data-loc-id="<?= (int) $loc->id ?>"
                                                    data-loc-parent-id="<?= $loc->parentId !== null ? (int) $loc->parentId : '' ?>"
                                                    data-loc-type="<?= e($loc->type->value) ?>"
                                                    data-loc-name="<?= e($loc->name) ?>"
                                                    data-loc-code="<?= e($loc->code ?? '') ?>"
                                                    data-loc-description="<?= e($loc->description ?? '') ?>"
                                                    data-loc-sort-order="<?= (int) $loc->sortOrder ?>"
                                                    data-loc-is-active="<?= $loc->isActive ? '1' : '0' ?>"
                                                    title="<?= _e('locations.table.btn_edit') ?>">
                                                <?= svg_icon('edit') ?>
                                            </button>
                                            <form method="post" action="/locations/<?= (int) $loc->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit"
                                                        class="btn btn-outline btn-xs"
                                                        title="<?= $loc->isActive ? _e('locations.table.btn_deactivate') : _e('locations.table.btn_activate') ?>">
                                                    <?= svg_icon('power') ?>
                                                </button>
                                            </form>
                                            <?php if ($canDelete): ?>
                                                <form method="post" action="/locations/<?= (int) $loc->id ?>/delete" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit"
                                                            class="btn btn-outline btn-xs text-danger"
                                                            data-confirm="<?= _e('locations.confirm_delete', ['name' => $loc->fullPath]) ?>"
                                                            data-confirm-title="<?= _e('locations.confirm_delete_title') ?>"
                                                            data-confirm-type="danger"
                                                            data-confirm-btn="<?= _e('locations.confirm_delete_btn') ?>"
                                                            title="<?= _e('locations.table.btn_delete') ?>">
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
        $paginationItemCount = count($locations);
        include dirname(__DIR__) . '/partials/pagination.php';
        ?>
    </div>

    <?php if ($canManage): ?>
        <div id="modal-location-form" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="location-modal-title">
            <div class="app-modal-dialog">
                <div class="flex-between mb-lg">
                    <h3 id="location-modal-title" class="mt-none mb-none" data-loc-modal-title="true"><?= _e('locations.modal.create_title') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-location-form" aria-label="<?= _e('locations.modal.btn_close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/locations" id="location-crud-form" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="loc_type"><?= _e('locations.form.type_label') ?></label>
                            <select id="loc_type" name="type" class="form-control" required>
                                <?php foreach ($locationTypes as $lt): ?>
                                    <option value="<?= e($lt->value) ?>"><?= e($lt->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none" id="loc-parent-group">
                            <label for="loc_parent_id"><?= _e('locations.form.parent_label') ?></label>
                            <select id="loc_parent_id" name="parent_id" class="form-control">
                                <option value=""><?= _e('locations.form.parent_none') ?></option>
                                <?php foreach ($activeLocations as $optLoc): ?>
                                    <?php if ($optLoc->type->canHaveChildren()): ?>
                                        <option value="<?= (int) $optLoc->id ?>" data-loc-node-type="<?= e($optLoc->type->value) ?>">
                                            <?= e($optLoc->fullPath) ?> (<?= e($optLoc->type->label()) ?>)
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="loc_name"><?= _e('locations.form.name_label') ?></label>
                            <input type="text" id="loc_name" name="name" class="form-control" required maxlength="150" placeholder="<?= _e('locations.form.name_ph') ?>">
                        </div>

                        <div class="form-group mb-none">
                            <label for="loc_code"><?= _e('locations.form.code_label') ?></label>
                            <input type="text" id="loc_code" name="code" class="form-control text-mono" maxlength="50" placeholder="<?= _e('locations.form.code_ph') ?>">
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="loc_description"><?= _e('locations.form.description_label') ?></label>
                        <input type="text" id="loc_description" name="description" class="form-control" maxlength="500" placeholder="<?= _e('locations.form.description_ph') ?>">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="loc_sort_order"><?= _e('locations.form.sort_order_label') ?></label>
                            <input type="number" id="loc_sort_order" name="sort_order" class="form-control" min="0" max="99999" value="100">
                        </div>

                        <div class="form-group mb-none">
                            <label for="loc_is_active"><?= _e('locations.form.status_label') ?></label>
                            <select id="loc_is_active" name="is_active" class="form-control">
                                <option value="1"><?= _e('locations.status.active') ?></option>
                                <option value="0"><?= _e('locations.status.inactive') ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-location-form"><?= _e('locations.modal.btn_cancel') ?></button>
                        <button type="submit" class="btn btn-primary" data-loc-modal-submit="true"><?= _e('locations.modal.btn_save') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
