<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var \App\Models\CiBaseline $baseline
 * @var list<\App\Models\CiBaselineItem> $items
 * @var list<\App\Models\CiBaseline> $allBaselines
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div class="action-group">
            <h2><?= e($baseline->name) ?></h2>
            <span class="badge <?= e($baseline->status->badgeClass()) ?>"><?= e($baseline->status->label()) ?></span>
        </div>
        <div class="action-group">
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.baseline_detail.btn_back') ?></a>
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="btn btn-outline btn-sm"><?= _e('cmdb.baseline_detail.btn_diff') ?></a>
            <?php if ($baseline->status === \App\Enums\CiBaselineStatus::DRAFT && !is_revisor() && \App\Core\Session::hasPermission('cmdb.baseline_manage')): ?>
                <form method="post" action="/cmdb/baselines/<?= (int) $baseline->id ?>/approve"
                      data-confirm="<?= _e('cmdb.baseline_detail.confirm_approve_msg') ?>"
                      data-confirm-title="<?= _e('cmdb.baseline_detail.confirm_approve_title') ?>"
                      data-confirm-type="primary"
                      data-confirm-btn="<?= _e('cmdb.baseline_detail.btn_approve') ?>"
                      class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('cmdb.baseline_detail.btn_approve') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <div class="grid-two-col">
            <dl class="meta-list">
                <dt><?= _e('cmdb.baseline_detail.meta_service') ?></dt>
                <dd><strong><?= $baseline->serviceCiName ? e($baseline->serviceCiName) : _e('cmdb.baseline_detail.service_global') ?></strong></dd>

                <dt><?= _e('cmdb.baseline_detail.meta_frozen_at') ?></dt>
                <dd><?= e(format_datetime($baseline->createdAt)) ?></dd>

                <dt><?= _e('cmdb.baseline_detail.meta_created_by') ?></dt>
                <dd><?= e($baseline->createdByName) ?></dd>

                <dt><?= _e('cmdb.baseline_detail.meta_approved_by') ?></dt>
                <dd>
                    <?php if ($baseline->approvedByName): ?>
                        <?= _e('cmdb.baseline_detail.approved_by_on', [
                            'name'     => $baseline->approvedByName,
                            'datetime' => format_datetime($baseline->approvedAt),
                        ]) ?>
                    <?php else: ?>
                        <span class="text-muted"><?= _e('cmdb.baseline_detail.not_approved_yet') ?></span>
                    <?php endif; ?>
                </dd>
            </dl>
            <div>
                <strong><?= _e('cmdb.baseline_detail.description_label') ?></strong>
                <p class="text-muted mb-none"><?= $baseline->description ? nl2br(e($baseline->description)) : _e('cmdb.baseline_detail.description_empty') ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'cmdb_baseline_items') ?>">
    <div class="card-header flex-between">
        <h3><?= _e('cmdb.baseline_detail.items_heading', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($items)]) ?></h3>
        <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="action-group">
            <select name="compare_with" class="form-control form-control-sm">
                <option value=""><?= _e('cmdb.baseline_detail.compare_live_option') ?></option>
                <?php foreach ($allBaselines as $ob): ?>
                    <?php if ($ob->id !== $baseline->id): ?>
                        <option value="<?= (int) $ob->id ?>"><?= _e('cmdb.baseline_detail.compare_other_option', ['number' => $ob->baselineNumber, 'name' => $ob->name]) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-outline btn-sm"><?= _e('cmdb.baseline_detail.btn_compare') ?></button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.baseline_detail.col_ci_number') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_name') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_type') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_snapshot_status') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_ip_address') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_location') ?></th>
                    <th><?= _e('cmdb.baseline_detail.col_frozen_attributes') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <?php
                    $snap = $item->snapshotData;
                    $typeLabel = ($ciTypeLabels[$item->ciType] ?? null)
                        ?? \App\Models\CustomCiType::resolveOptional($item->ciType)?->label()
                        ?? $item->ciType;
                    $snapStatusRaw = isset($snap['status']) ? (string) $snap['status'] : '';
                    $snapStatusLabel = $snapStatusRaw !== ''
                        ? (\App\Enums\CiStatus::tryFrom($snapStatusRaw)?->label() ?? $snapStatusRaw)
                        : '–';
                    ?>
                    <tr>
                        <td>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="text-mono text-bold">
                                <?= e($item->ciNumber) ?>
                            </a>
                        </td>
                        <td><?= e($item->ciName) ?></td>
                        <td><span class="badge badge-neutral"><?= e($typeLabel) ?></span></td>
                        <td><?= e($snapStatusLabel) ?></td>
                        <td><code><?= e((string) ($snap['ip_address'] ?? '–')) ?></code></td>
                        <td><?= e((string) ($snap['location'] ?? '–')) ?></td>
                        <td>
                            <?php if (!empty($snap['attributes']) && is_array($snap['attributes'])): ?>
                                <details>
                                    <summary class="text-primary"><?= _e('cmdb.baseline_detail.show_attributes_count', ['count' => count($snap['attributes'])]) ?></summary>
                                    <pre class="cmdb-json-pre"><?= e((string) json_encode($snap['attributes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                </details>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right cell-nowrap">
                            <?php if (\App\Core\Session::hasPermission('cmdb.topology_view')): ?>
                                <a href="/cmdb/<?= (int) $item->ciId ?>/topology" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_topology') ?></a>
                            <?php endif; ?>
                            <a href="/cmdb/<?= (int) $item->ciId ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_open') ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($items);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
