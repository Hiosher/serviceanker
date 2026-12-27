<?php
declare(strict_types=1);

use App\Models\ServiceCenter;
use App\Models\TicketCategory;

/**
 * @var TicketCategory|null $category
 * @var list<ServiceCenter> $serviceCenters
 * @var string $title
 */

$isEdit = $category !== null;
$actionUrl = $isEdit ? '/admin/categories/' . (int) $category->id : '/admin/categories';
$csrfToken = \App\Core\Session::getCsrfToken();

$assignedCenterIds = $isEdit ? $category->serviceCenterIds : [];
$isGlobal = $isEdit ? $category->isGlobal : false;
$appliesToTickets = $isEdit ? $category->appliesToTickets : true;
$appliesToKb = $isEdit ? $category->appliesToKb : true;
$isActive = $isEdit ? $category->isActive : true;
$sortOrder = $isEdit ? $category->sortOrder : 0;
$currentColor = $isEdit ? $category->color : 'slate';
$currentIcon = $isEdit ? $category->icon : 'folder';

$colors = [
    'slate'   => __('admin.categories.colors.slate'),
    'blue'    => __('admin.categories.colors.blue'),
    'cyan'    => __('admin.categories.colors.cyan'),
    'indigo'  => __('admin.categories.colors.indigo'),
    'purple'  => __('admin.categories.colors.purple'),
    'amber'   => __('admin.categories.colors.amber'),
    'orange'  => __('admin.categories.colors.orange'),
    'yellow'  => __('admin.categories.colors.yellow'),
    'green'   => __('admin.categories.colors.green'),
    'emerald' => __('admin.categories.colors.emerald'),
    'teal'    => __('admin.categories.colors.teal'),
    'red'     => __('admin.categories.colors.red'),
];
?>
<div class="card adm-cat-form-card" id="admin-category-form-root" data-is-edit="<?= $isEdit ? '1' : '0' ?>">
    <div class="card-header flex-between flex-end">
        <a href="/admin/categories" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('admin.common.back_to_overview') ?>
        </a>
    </div>

    <div class="card-body">
        <form method="post" action="<?= e((string) $actionUrl) ?>" class="form-stack">
            <?= \App\Middleware\CsrfMiddleware::field() ?>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="name"><?= _e('admin.categories.form.field_name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                           placeholder="<?= _e('admin.categories.form.field_name_ph') ?>" value="<?= e((string) ($category?->name ?? '')) ?>"
                           data-cat-name-input="1">
                </div>

                <div class="form-group mb-none">
                    <label for="slug"><?= _e('admin.categories.form.field_slug') ?></label>
                    <input type="text" id="slug" name="slug" class="form-control text-mono" maxlength="100"
                           placeholder="<?= _e('admin.categories.form.field_slug_ph') ?>" value="<?= e((string) ($category?->slug ?? '')) ?>">
                    <small class="form-hint"><?= _e('admin.categories.form.field_slug_hint') ?></small>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="description"><?= _e('admin.categories.form.field_description') ?></label>
                <input type="text" id="description" name="description" class="form-control" maxlength="255"
                       placeholder="<?= _e('admin.categories.form.field_description_ph') ?>" value="<?= e((string) ($category?->description ?? '')) ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="icon"><?= _e('admin.categories.form.field_icon') ?></label>
                    <input type="text" id="icon" name="icon" class="form-control" maxlength="50"
                           placeholder="<?= _e('admin.categories.form.field_icon_ph') ?>" value="<?= e((string) $currentIcon) ?>">
                </div>

                <div class="form-group mb-none">
                    <label for="color"><?= _e('admin.categories.form.field_color') ?></label>
                    <select id="color" name="color" class="form-control">
                        <?php foreach ($colors as $colKey => $colLabel): ?>
                            <option value="<?= e((string) $colKey) ?>" <?= ($currentColor === $colKey) ? 'selected' : '' ?>>
                                <?= e((string) $colLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="adm-cat-sc-box">
                <div class="form-group mb-none">
                    <label class="adm-cat-check-label">
                        <input type="checkbox" id="is_global" name="is_global" value="1" <?= $isGlobal ? 'checked' : '' ?> data-cat-global-toggle="1">
                        <span><?= svg_icon('world') ?> <strong><?= _e('admin.categories.form.field_is_global') ?></strong></span>
                    </label>
                </div>

                <div id="service_centers_container" class="adm-cat-sc-section<?= $isGlobal ? ' is-hidden' : '' ?>">
                    <label class="adm-cat-sc-heading"><?= _e('admin.categories.form.field_centers') ?></label>
                    <div class="adm-cat-sc-grid">
                        <?php foreach ($serviceCenters as $sc): ?>
                            <label class="adm-cat-sc-card">
                                <input type="checkbox" name="service_center_ids[]" value="<?= (int) $sc->id ?>"
                                       <?= in_array($sc->id, $assignedCenterIds, true) ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= e((string) ($sc->codePrefix ? "[{$sc->codePrefix}] " : '')) ?><?= e((string) $sc->name) ?></strong>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="grid-two-col">
                <div>
                    <label class="adm-cat-group-title"><?= _e('admin.categories.form.group_scopes') ?></label>
                    <div class="adm-cat-check-stack">
                        <label class="adm-cat-check-label">
                            <input type="checkbox" name="applies_to_tickets" value="1" <?= $appliesToTickets ? 'checked' : '' ?>>
                            <span><?= _e('admin.categories.scope_tickets') ?></span>
                        </label>
                        <label class="adm-cat-check-label">
                            <input type="checkbox" name="applies_to_kb" value="1" <?= $appliesToKb ? 'checked' : '' ?>>
                            <span><?= _e('admin.categories.form.scope_kb_label') ?></span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="adm-cat-group-title"><?= _e('admin.categories.form.group_options') ?></label>
                    <div class="form-group mb-none">
                        <label for="sort_order"><?= _e('admin.categories.form.field_sort_order') ?></label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control form-control-sm adm-cat-sort-input" value="<?= (int) $sortOrder ?>">
                    </div>
                    <label class="adm-cat-check-label adm-cat-active-toggle">
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span><strong><?= _e('admin.categories.form.field_is_active') ?></strong></span>
                    </label>
                </div>
            </div>

            <div class="adm-cat-form-actions">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= $isEdit ? _e('admin.common.save_changes') : _e('admin.categories.form.btn_create_submit') ?>
                </button>
                <a href="/admin/categories" class="btn btn-outline"><?= _e('admin.common.cancel') ?></a>
            </div>
        </form>
    </div>
</div>
