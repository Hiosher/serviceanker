<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiBaseline> $baselines
 * @var string $selectedStatus
 * @var list<\App\Models\ConfigurationItem> $services
 * @var int $openDriftsCount
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.baselines.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($baselines)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
            <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_inventory') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.drift_view') || \App\Core\Session::hasPermission('cmdb.drift_manage')): ?>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">
                <?= _e('cmdb.common.btn_drifts') ?>
                <?php if ($openDriftsCount > 0): ?>
                    <span class="badge badge-danger"><?= (int) $openDriftsCount ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.policy_manage')): ?>
            <a href="/cmdb/health" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_health') ?></a>
        <?php endif; ?>
        <?php if (!is_revisor() && \App\Core\Session::hasPermission('cmdb.baseline_manage')): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-baseline">
                <?= svg_icon('plus') ?> <?= _e('cmdb.baselines.btn_freeze_new') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/cmdb/baselines" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('cmdb.common.label_status') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.common.label_all_statuses') ?></option>
                <?php foreach ([\App\Enums\CiBaselineStatus::DRAFT, \App\Enums\CiBaselineStatus::ACTIVE, \App\Enums\CiBaselineStatus::SUPERSEDED] as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>><?= e($st->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
            <?php if ($selectedStatus !== ''): ?>
                <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.baselines.col_number') ?></th>
                    <th><?= _e('cmdb.baselines.col_name') ?></th>
                    <th><?= _e('cmdb.baselines.col_service') ?></th>
                    <th><?= _e('cmdb.baselines.col_status') ?></th>
                    <th><?= _e('cmdb.baselines.col_items') ?></th>
                    <th><?= _e('cmdb.baselines.col_created_by') ?></th>
                    <th><?= _e('cmdb.baselines.col_approval') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($baselines)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell"><?= _e('cmdb.baselines.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($baselines as $base): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="text-mono text-bold">
                                    <?= e($base->baselineNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?= e($base->name) ?>
                                <?php if ($base->description): ?>
                                    <div><small class="text-muted"><?= e(mb_strimwidth($base->description, 0, 60, '…')) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $base->serviceCiName ? e($base->serviceCiName) : '<span class="text-muted">–</span>' ?>
                            </td>
                            <td>
                                <span class="badge <?= e($base->status->badgeClass()) ?>">
                                    <?= e($base->status->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= _e('cmdb.baselines.items_count_badge', ['count' => (int) $base->itemCount]) ?></span>
                            </td>
                            <td>
                                <?= e($base->createdByName) ?>
                                <div><small class="text-muted"><?= e(format_datetime($base->createdAt)) ?></small></div>
                            </td>
                            <td>
                                <?php if ($base->approvedByName): ?>
                                    <?= e($base->approvedByName) ?>
                                    <div><small class="text-muted"><?= e(format_datetime($base->approvedAt)) ?></small></div>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('cmdb.baselines.approval_pending') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right cell-nowrap">
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>/diff" class="btn btn-outline btn-xs"><?= _e('cmdb.baselines.btn_diff') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($baselines); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<div id="modal-create-baseline" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.baselines.modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-baseline" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/baselines" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>

            <div class="form-group mb-none">
                <label for="base-name"><?= _e('cmdb.baselines.field_name') ?></label>
                <input type="text" id="base-name" name="name" class="form-control" placeholder="<?= _e('cmdb.baselines.field_name_ph') ?>" required>
            </div>

            <div class="form-group mb-none">
                <label for="base-desc"><?= _e('cmdb.baselines.field_description') ?></label>
                <textarea id="base-desc" name="description" class="form-control" rows="2" placeholder="<?= _e('cmdb.baselines.field_description_ph') ?>"></textarea>
            </div>

            <div class="form-group mb-none">
                <label for="base-service"><?= _e('cmdb.baselines.field_service') ?></label>
                <select id="base-service" name="service_ci_id" class="form-control">
                    <option value=""><?= _e('cmdb.baselines.field_service_none') ?></option>
                    <?php foreach ($services as $svc): ?>
                        <?php if ($svc->type->value === 'service'): ?>
                            <option value="<?= (int) $svc->id ?>"><?= e($svc->name) ?> (<?= e($svc->ciNumber) ?>)</option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label><?= _e('cmdb.baselines.field_cis') ?></label>
                <small class="text-muted"><?= _e('cmdb.baselines.field_cis_hint') ?></small>
                <div class="cmdb-snapshot-list">
                    <?php foreach ($services as $c): ?>
                        <label class="cmdb-snapshot-option">
                            <input type="checkbox" name="ci_ids[]" value="<?= (int) $c->id ?>">
                            <span>
                                <strong><?= e($c->ciNumber) ?></strong>: <?= e($c->name) ?>
                                <span class="badge badge-neutral"><?= e($c->type->label()) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-baseline"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.baselines.btn_submit_freeze') ?></button>
            </div>
        </form>
    </div>
</div>
