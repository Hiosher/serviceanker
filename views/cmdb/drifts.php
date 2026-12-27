<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiDrift> $drifts
 * @var int|null $selectedCiId
 * @var string|null $selectedStatus
 * @var list<\App\Models\ConfigurationItem> $allCis
 */
$selectedStatus = $selectedStatus ?? 'open';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.drifts.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($drifts)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
            <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_inventory') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.baseline_manage')): ?>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_baselines') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.policy_manage')): ?>
            <a href="/cmdb/health" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_health') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/cmdb/drifts" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="filter-ci"><?= _e('cmdb.drifts.filter_ci_label') ?></label>
            <select id="filter-ci" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.drifts.filter_ci_all') ?></option>
                <?php foreach ($allCis as $c): ?>
                    <option value="<?= (int) $c->id ?>" <?= $selectedCiId === $c->id ? 'selected' : '' ?>>
                        <?= e($c->ciNumber) ?> – <?= e($c->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="filter-status"><?= _e('cmdb.drifts.filter_status_label') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="open" <?= $selectedStatus === 'open' ? 'selected' : '' ?>><?= _e('cmdb.drifts.filter_status_open') ?></option>
                <option value="resolved" <?= $selectedStatus === 'resolved' ? 'selected' : '' ?>><?= _e('cmdb.drifts.filter_status_resolved') ?></option>
                <option value="all" <?= $selectedStatus === 'all' ? 'selected' : '' ?>><?= _e('cmdb.drifts.filter_status_all') ?></option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
            <?php if ($selectedCiId !== null || $selectedStatus !== 'open'): ?>
                <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.drifts.col_ci') ?></th>
                    <th><?= _e('cmdb.drifts.col_drift_type') ?></th>
                    <th><?= _e('cmdb.drifts.col_field') ?></th>
                    <th><?= _e('cmdb.drifts.col_expected') ?></th>
                    <th><?= _e('cmdb.drifts.col_actual') ?></th>
                    <th><?= _e('cmdb.drifts.col_detected_at') ?></th>
                    <th><?= _e('cmdb.drifts.col_status') ?></th>
                    <th class="text-right"><?= _e('cmdb.drifts.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($drifts)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell"><?= _e('cmdb.drifts.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($drifts as $drift): ?>
                        <?php
                        $expectedVal = (string) ($drift->expectedValue ?? '');
                        $actualVal = (string) ($drift->actualValue ?? '');
                        ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $drift->ciId ?>" class="text-mono text-bold">
                                    <?= e($drift->ciNumber) ?>
                                </a>
                                <div><?= e($drift->ciName) ?></div>
                            </td>
                            <td>
                                <span class="badge badge-warning">
                                    <?= e($drift->driftType->label()) ?>
                                </span>
                                <?php if ($drift->baselineNumber): ?>
                                    <div><small class="text-muted"><?= _e('cmdb.drifts.baseline_prefix', ['number' => $drift->baselineNumber]) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($drift->fieldName) ?></code></td>
                            <td class="text-success"><strong><?= e($expectedVal !== '' ? $expectedVal : __('cmdb.common.empty_value')) ?></strong></td>
                            <td class="text-danger"><strong><?= e($actualVal !== '' ? $actualVal : __('cmdb.common.empty_value')) ?></strong></td>
                            <td class="text-muted">
                                <?= e(format_datetime($drift->detectedAt)) ?>
                            </td>
                            <td>
                                <span class="badge <?= e($drift->status->badgeClass()) ?>">
                                    <?= e($drift->status->label()) ?>
                                </span>
                                <?php if (!empty($drift->resolutionNotes)): ?>
                                    <div><small class="text-muted"><?= e($drift->resolutionNotes) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right cell-nowrap">
                                <?php
                                $isDriftOpen = in_array($drift->status, [\App\Enums\CiDriftStatus::DETECTED, \App\Enums\CiDriftStatus::ACKNOWLEDGED], true);
                                $canManageDrifts = !is_revisor() && \App\Core\Session::hasPermission('cmdb.drift_manage');
                                ?>
                                <?php if ($isDriftOpen && $canManageDrifts): ?>
                                    <form method="post" action="/cmdb/drifts/<?= (int) $drift->id ?>/resolve" class="action-group drift-resolve-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <input type="text"
                                               name="notes"
                                               class="form-control form-control-xs drift-notes-input"
                                               placeholder="<?= _e('cmdb.drifts.notes_placeholder') ?>"
                                               aria-label="<?= _e('cmdb.drifts.notes_placeholder') ?>">
                                        <?php if ($drift->status === \App\Enums\CiDriftStatus::DETECTED): ?>
                                            <button type="submit" name="action" value="acknowledged" class="btn btn-outline btn-xs" title="<?= _e('cmdb.drifts.btn_acknowledge_title') ?>">
                                                <?= _e('cmdb.drifts.btn_acknowledge') ?>
                                            </button>
                                        <?php endif; ?>
                                        <button type="submit" name="action" value="accepted" class="btn btn-outline btn-xs" title="<?= _e('cmdb.drifts.btn_accept_title') ?>">
                                            <?= _e('cmdb.drifts.btn_accept') ?>
                                        </button>
                                        <button type="submit" name="action" value="reverted" class="btn btn-danger btn-xs"
                                                title="<?= _e('cmdb.drifts.btn_revert_title') ?>"
                                                data-confirm="<?= _e('cmdb.drifts.confirm_revert_msg') ?>"
                                                data-confirm-title="<?= _e('cmdb.drifts.confirm_revert_title') ?>"
                                                data-confirm-type="danger"
                                                data-confirm-btn="<?= _e('cmdb.drifts.confirm_revert_btn') ?>">
                                            <?= _e('cmdb.drifts.btn_revert') ?>
                                        </button>
                                    </form>
                                <?php elseif ($isDriftOpen): ?>
                                    <span class="text-muted">–</span>
                                <?php else: ?>
                                    <small class="text-muted"><?= _e('cmdb.drifts.resolved_by', ['name' => $drift->resolvedByName ?? __('cmdb.common.system_fallback')]) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($drifts); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
