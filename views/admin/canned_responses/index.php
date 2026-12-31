<?php
declare(strict_types=1);

use App\Models\CannedResponse;
use App\Models\ServiceCenter;

/**
 * @var list<CannedResponse> $cannedResponses
 * @var list<string> $categories
 * @var list<ServiceCenter> $serviceCenters
 * @var array<string, string> $placeholders
 * @var ?CannedResponse $editItem
 * @var ?int $selectedCenterId
 * @var ?string $selectedCategory
 * @var ?string $searchQuery
 * @var bool $canManage
 */

$cannedResponses  = $cannedResponses ?? [];
$categories       = $categories ?? [__('admin_templates.common.default_category')];
$serviceCenters   = $serviceCenters ?? [];
$placeholders     = $placeholders ?? [];
$editItem         = $editItem ?? null;
$selectedCenterId = $selectedCenterId ?? null;
$selectedCategory = $selectedCategory ?? null;
$searchQuery      = $searchQuery ?? null;
$canManage           = ($canManage ?? false) && !is_revisor();
$isSystemAdmin       = $isSystemAdmin ?? (\App\Core\Session::get('role_slug') === 'admin');
$manageableCenterIds = $manageableCenterIds ?? null;
$manageableCenters   = $isSystemAdmin
    ? $serviceCenters
    : array_values(array_filter(
        $serviceCenters,
        static fn(ServiceCenter $sc): bool => is_array($manageableCenterIds) && in_array($sc->id, $manageableCenterIds, true)
    ));
$canCreateNew        = $canManage && ($isSystemAdmin || $manageableCenters !== []);
$canViewMacros       = \App\Core\Session::hasPermission('macro.view') || \App\Core\Session::hasPermission('macro.manage');
$csrfToken           = \App\Core\Session::getCsrfToken();
?>
<?php
$hasActiveFilters = !empty($searchQuery) || $selectedCenterId !== null || !empty($selectedCategory);
?>
<div id="admin-canned-responses-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('admin_templates.canned_responses.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($cannedResponses)]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($canViewMacros): ?>
                <a href="/admin/macros" class="btn btn-outline btn-sm">
                    <?= svg_icon('zap') ?> <?= _e('admin_templates.canned_responses.index.link_macros') ?> <?= svg_icon('arrow-right') ?>
                </a>
            <?php endif; ?>
            <?php if ($canCreateNew): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-canned-response">
                    <?= svg_icon('plus') ?> <?= _e('admin_templates.canned_responses.index.btn_new') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <section class="card filter-card mb-lg">
        <form method="get" action="/admin/canned-responses" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>
            <div class="form-group filter-field-search">
                <label for="filter-q"><?= _e('admin_templates.canned_responses.index.filter_search_label') ?></label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm"
                       value="<?= e((string) ($searchQuery ?? '')) ?>" placeholder="<?= _e('admin_templates.canned_responses.index.filter_search_ph') ?>">
            </div>

            <div class="form-group filter-field">
                <label for="filter-sc"><?= _e('admin_templates.canned_responses.index.filter_sc_label') ?></label>
                <select id="filter-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin_templates.canned_responses.index.filter_sc_all') ?></option>
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= (int) $sc->id ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                            <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-cat"><?= _e('admin_templates.common.category') ?></label>
                <select id="filter-cat" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin_templates.canned_responses.index.filter_category_all') ?></option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e((string) $cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>>
                            <?= e((string) $cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin_templates.common.filter') ?></button>
                <?php if ($hasActiveFilters): ?>
                    <a href="/admin/canned-responses" class="btn btn-outline btn-sm"><?= _e('admin_templates.common.reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.canned_responses.index.th_title_preview') ?></th>
                                <th><?= _e('admin_templates.canned_responses.index.th_shortcut') ?></th>
                                <th><?= _e('admin_templates.canned_responses.index.th_category_scope') ?></th>
                                <th><?= _e('admin_templates.common.status') ?></th>
                                <?php if ($canManage): ?>
                                    <th class="text-right"><?= _e('admin_templates.common.actions') ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($cannedResponses === []): ?>
                                <tr>
                                    <td colspan="<?= $canManage ? 5 : 4 ?>" class="empty-cell">
                                        <?= _e('admin_templates.canned_responses.index.empty') ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($cannedResponses as $cr): ?>
                                    <tr>
                                        <td class="adm-cr-preview-cell">
                                            <div class="adm-cr-title"><?= e((string) $cr->title) ?></div>
                                            <div class="text-muted adm-cr-snippet">
                                                <?= e((string) substr($cr->content, 0, 160)) ?><?= strlen($cr->content) > 160 ? '…' : '' ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($cr->shortcut !== null): ?>
                                                <code class="badge badge-info text-mono"><?= e((string) $cr->shortcut) ?></code>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><span class="badge badge-neutral"><?= e((string) $cr->category) ?></span></div>
                                            <div class="text-muted adm-cr-scope">
                                                <?php if ($cr->isGlobal()): ?>
                                                    <?= svg_icon('globe', ['class' => 'adm-cr-scope-icon']) ?> <?= _e('admin_templates.canned_responses.index.scope_global_all') ?>
                                                <?php else: ?>
                                                    <?= svg_icon('building', ['class' => 'adm-cr-scope-icon']) ?> <?= $cr->serviceCenterName !== null ? e((string) $cr->serviceCenterName) : _e('admin_templates.common.center_fallback', ['id' => (int) $cr->serviceCenterId]) ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($cr->isActive): ?>
                                                <span class="badge badge-success"><?= _e('admin_templates.common.active') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('admin_templates.common.inactive') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($canManage): ?>
                                            <?php
                                            $canManageRow = $isSystemAdmin
                                                || ($cr->serviceCenterId !== null && is_array($manageableCenterIds) && in_array($cr->serviceCenterId, $manageableCenterIds, true));
                                            ?>
                                            <td class="text-right adm-cr-actions-cell">
                                                <?php if ($canManageRow): ?>
                                                    <div class="action-group">
                                                        <a href="/admin/canned-responses?edit=<?= (int) $cr->id ?>" class="btn btn-outline btn-xs" title="<?= _e('admin_templates.common.edit') ?>">
                                                            <?= svg_icon('edit') ?> <?= _e('admin_templates.common.edit') ?>
                                                        </a>
                                                        <form method="post" action="/admin/canned-responses/<?= (int) $cr->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                            <input type="hidden" name="is_active" value="<?= $cr->isActive ? '0' : '1' ?>">
                                                            <button type="submit" class="btn btn-outline btn-xs" title="<?= $cr->isActive ? _e('admin_templates.common.deactivate') : _e('admin_templates.common.activate') ?>">
                                                                <?= $cr->isActive ? _e('admin_templates.common.deactivate') : _e('admin_templates.common.activate') ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/canned-responses/<?= (int) $cr->id ?>/delete" class="inline-form"
                                                              data-confirm="<?= _e('admin_templates.canned_responses.index.delete_confirm') ?>"
                                                              data-confirm-title="<?= _e('admin_templates.canned_responses.index.delete_confirm_title') ?>"
                                                              data-confirm-type="danger"
                                                              data-confirm-btn="<?= _e('admin_templates.common.delete') ?>">
                                                            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-xs text-danger" title="<?= _e('admin_templates.common.delete') ?>">
                                                                <?= svg_icon('trash') ?>
                                                            </button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">–</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
        </div>
        <?php
        $paginationItemCount = count($cannedResponses);
        require __DIR__ . '/../../partials/pagination.php';
        ?>
    </section>

    <?php if ($canCreateNew): ?>
        <div id="modal-canned-response"
             class="app-modal-overlay"
             data-modal-overlay="true"<?= $editItem !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/canned-responses"' : '' ?>
             role="dialog"
             aria-modal="true"
             aria-labelledby="cannedResponseModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="cannedResponseModalTitle" class="mt-none mb-none"><?= $editItem !== null ? _e('admin_templates.canned_responses.modal.title_edit') : _e('admin_templates.canned_responses.modal.title_create') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-canned-response" aria-label="<?= _e('admin_templates.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post"
                      action="<?= $editItem !== null ? '/admin/canned-responses/' . (int) $editItem->id : '/admin/canned-responses' ?>"
                      class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="cr-title"><?= _e('admin_templates.canned_responses.modal.field_title') ?></label>
                        <input type="text" id="cr-title" name="title" class="form-control" required maxlength="150"
                               value="<?= e((string) ($editItem?->title ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.canned_responses.modal.field_title_ph') ?>">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="cr-category"><?= _e('admin_templates.canned_responses.modal.field_category') ?></label>
                            <input type="text" id="cr-category" name="category" class="form-control" required maxlength="64"
                                   value="<?= e((string) ($editItem?->category ?? __('admin_templates.common.default_category'))) ?>"
                                   placeholder="<?= _e('admin_templates.canned_responses.modal.field_category_ph') ?>">
                        </div>

                        <div class="form-group mb-none">
                            <label for="cr-shortcut"><?= _e('admin_templates.canned_responses.modal.field_shortcut') ?></label>
                            <input type="text" id="cr-shortcut" name="shortcut" class="form-control text-mono" maxlength="32"
                                   value="<?= e((string) ($editItem?->shortcut ?? '')) ?>"
                                   placeholder="<?= _e('admin_templates.canned_responses.modal.field_shortcut_ph') ?>">
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="cr-sc"><?= _e('admin_templates.canned_responses.modal.field_scope') ?></label>
                        <select id="cr-sc" name="service_center_id" class="form-control" data-searchable="true"<?= $isSystemAdmin ? '' : ' required' ?>>
                            <?php if ($isSystemAdmin): ?>
                                <option value=""><?= _e('admin_templates.canned_responses.modal.scope_global_full') ?></option>
                            <?php endif; ?>
                            <?php foreach ($manageableCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editItem?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-none">
                        <label for="cr-content"><?= _e('admin_templates.canned_responses.modal.field_content') ?></label>
                        <textarea id="cr-content" name="content" rows="7" class="form-control" required
                                  placeholder="<?= _e('admin_templates.canned_responses.modal.field_content_ph') ?>"><?= e((string) ($editItem?->content ?? '')) ?></textarea>
                    </div>

                    <?php if ($placeholders !== []): ?>
                        <details class="cmdb-extra-details">
                            <summary><?= _e('admin_templates.canned_responses.modal.placeholders_summary') ?></summary>
                            <div class="adm-cr-placeholder-list mt-sm">
                                <?php foreach ($placeholders as $phKey => $phDesc): ?>
                                    <div class="adm-cr-placeholder-item">
                                        <button type="button" class="btn btn-outline btn-xs text-mono"
                                                data-cr-insert-placeholder="<?= e((string) $phKey) ?>">
                                            <?= e((string) $phKey) ?>
                                        </button>
                                        <span class="text-muted adm-cr-placeholder-desc"><?= e((string) $phDesc) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <div class="form-group mb-none">
                        <label class="adm-cr-check-label">
                            <input type="checkbox" name="is_active" value="1" <?= ($editItem === null || $editItem->isActive) ? 'checked' : '' ?>>
                            <span><?= _e('admin_templates.canned_responses.modal.field_active') ?></span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-canned-response"><?= _e('admin_templates.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= $editItem !== null ? _e('admin_templates.common.save_changes') : _e('admin_templates.canned_responses.modal.btn_save_create') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
