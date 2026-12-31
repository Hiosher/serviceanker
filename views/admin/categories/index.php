<?php
declare(strict_types=1);

use App\Models\ServiceCenter;
use App\Models\TicketCategory;

/**
 * @var list<TicketCategory> $categories
 * @var list<ServiceCenter> $serviceCenters
 * @var int|null $selectedCenterId
 * @var string|null $selectedScope
 * @var string $selectedStatus
 * @var string $searchQuery
 * @var string $title
 */

$canManage = \App\Core\Session::hasPermission('category.manage')
    && !is_revisor();
$csrfToken = \App\Core\Session::getCsrfToken();
$hasActiveFilters = $selectedCenterId !== null || $selectedScope !== null || $selectedStatus !== '' || $searchQuery !== '';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral" data-vp-sync="count"><?= _e('admin.categories.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($categories)]) ?></span>
    </div>
    <?php if ($canManage): ?>
        <div class="page-toolbar-right action-group">
            <a href="/admin/categories/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('admin.categories.btn_new_category') ?>
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/admin/categories" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="filter_q"><?= _e('admin.categories.filter_search_label') ?></label>
            <input type="text" id="filter_q" name="q" class="form-control form-control-sm" placeholder="<?= _e('admin.categories.filter_search_ph') ?>" value="<?= e((string) $searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter_sc"><?= _e('admin.categories.filter_sc_label') ?></label>
            <select id="filter_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin.categories.filter_sc_all') ?></option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= (int) $sc->id ?>" <?= ($selectedCenterId === $sc->id) ? 'selected' : '' ?>>
                        <?= e((string) $sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_scope"><?= _e('admin.categories.filter_scope_label') ?></label>
            <select id="filter_scope" name="scope" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin.categories.filter_scope_all') ?></option>
                <option value="tickets" <?= ($selectedScope === 'tickets') ? 'selected' : '' ?>><?= _e('admin.categories.scope_tickets') ?></option>
                <option value="kb" <?= ($selectedScope === 'kb') ? 'selected' : '' ?>><?= _e('admin.categories.scope_kb') ?></option>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_status"><?= _e('admin.common.status') ?></label>
            <select id="filter_status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin.categories.filter_status_all') ?></option>
                <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>><?= _e('admin.common.active') ?></option>
                <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>><?= _e('admin.common.disabled') ?></option>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin.common.filter') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a href="/admin/categories" class="btn btn-outline btn-sm"><?= _e('admin.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th class="adm-cat-col-sort"><?= _e('admin.categories.th_sort') ?></th>
                    <th><?= _e('admin.categories.th_category') ?></th>
                    <th><?= _e('admin.categories.th_slug') ?></th>
                    <th><?= _e('admin.categories.th_service_centers') ?></th>
                    <th><?= _e('admin.categories.th_scopes') ?></th>
                    <th class="text-center"><?= _e('admin.common.status') ?></th>
                    <?php if ($canManage): ?>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($categories === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 7 : 6 ?>" class="empty-cell">
                            <?= _e('admin.categories.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($categories as $cat): ?>
                        <tr class="<?= !$cat->isActive ? 'adm-cat-row-inactive' : '' ?>">
                            <td class="text-mono text-muted adm-cat-cell-middle">
                                <?= (int) $cat->sortOrder ?>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <div class="adm-cat-item">
                                    <span class="adm-cat-icon-box">
                                        <?= svg_icon((string) ($cat->icon ?: 'folder')) ?>
                                    </span>
                                    <div>
                                        <strong><?= e((string) $cat->name) ?></strong>
                                        <?php if ($cat->description): ?>
                                            <div class="text-muted adm-cat-desc"><?= e((string) $cat->description) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <code class="adm-cat-slug"><?= e((string) $cat->slug) ?></code>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <?php if ($cat->isGlobal): ?>
                                    <span class="badge badge-info">
                                        <?= svg_icon('world') ?> <?= _e('admin.categories.badge_global') ?>
                                    </span>
                                <?php elseif ($cat->serviceCenterNames !== []): ?>
                                    <div class="adm-cat-badge-list">
                                        <?php foreach ($cat->serviceCenterNames as $scName): ?>
                                            <span class="badge badge-neutral"><?= e((string) $scName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-warning"><?= _e('admin.categories.badge_no_centers') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <div class="adm-cat-badge-list">
                                    <?php if ($cat->appliesToTickets): ?>
                                        <span class="badge badge-neutral"><?= _e('admin.categories.badge_tickets') ?></span>
                                    <?php endif; ?>
                                    <?php if ($cat->appliesToKb): ?>
                                        <span class="badge badge-neutral"><?= _e('admin.categories.badge_kb') ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-center adm-cat-cell-middle">
                                <?php if ($cat->isActive): ?>
                                    <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin.common.disabled') ?></span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-right adm-cat-cell-middle adm-cat-actions-cell">
                                    <div class="action-group">
                                        <a href="/admin/categories/<?= (int) $cat->id ?>/edit" class="btn btn-outline btn-xs" title="<?= _e('admin.common.edit') ?>">
                                            <?= svg_icon('pencil') ?>
                                        </a>

                                        <form method="post" action="/admin/categories/<?= (int) $cat->id ?>/toggle" class="inline-form">
                                            <?= \App\Middleware\CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-outline btn-xs" title="<?= $cat->isActive ? _e('admin.common.deactivate') : _e('admin.common.activate') ?>">
                                                <?= svg_icon($cat->isActive ? 'eye-off' : 'eye') ?>
                                            </button>
                                        </form>

                                        <form method="post" action="/admin/categories/<?= (int) $cat->id ?>/delete" class="inline-form"
                                              data-confirm="<?= _e('admin.categories.confirm_delete', ['name' => (string) $cat->name]) ?>"
                                              data-confirm-title="<?= _e('admin.categories.confirm_delete_title') ?>"
                                              data-confirm-type="danger"
                                              data-confirm-btn="<?= _e('admin.common.delete') ?>">
                                            <?= \App\Middleware\CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-danger btn-xs" title="<?= _e('admin.common.delete') ?>">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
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
    $paginationItemCount = count($categories);
    require __DIR__ . '/../../partials/pagination.php';
    ?>
</div>
