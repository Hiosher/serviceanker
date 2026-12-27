<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\Contract> $contracts
 * @var string $selectedStatus
 * @var string $selectedType
 * @var string $selectedHasCosts
 * @var string $searchQuery
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 * @var int $openViolationsCount
 */
$selectedHasCosts = $selectedHasCosts ?? '';
$openViolationsCount = $openViolationsCount ?? 0;
$showCostColumn = false;
foreach ($contracts as $c) {
    if ($c->hasCosts) {
        $showCostColumn = true;
        break;
    }
}
$totalCols = $showCostColumn ? 9 : 8;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.contracts.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($contracts)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('contract.view')): ?>
            <a href="/contracts/health" class="btn btn-outline btn-sm">
                <?= svg_icon('shield-check') ?> <?= _e('cmdb.contracts.index.btn_health') ?>
                <?php if ($openViolationsCount > 0): ?>
                    <span class="badge badge-warning contract-toolbar-badge"><?= (int) $openViolationsCount ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('license.view')): ?>
            <a href="/licenses" class="btn btn-outline btn-sm">
                <?= svg_icon('shield') ?> <?= _e('cmdb.contracts.index.btn_licenses') ?>
            </a>
        <?php endif; ?>
        <?php if (!is_revisor() && \App\Core\Session::hasPermission('contract.create')): ?>
            <a href="/contracts/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('cmdb.contracts.index.btn_new') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/contracts" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="filter-q"><?= _e('cmdb.common.label_search') ?></label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="<?= _e('cmdb.contracts.index.filter_search_ph') ?>" value="<?= e($searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('cmdb.common.label_status') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.contracts.index.filter_status_all') ?></option>
                <?php foreach ($contractStatuses as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                        <?= e($st->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-type"><?= _e('cmdb.contracts.index.filter_type_label') ?></label>
            <select id="filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.contracts.index.filter_type_all') ?></option>
                <?php foreach ($contractTypes as $tp): ?>
                    <option value="<?= e($tp->value) ?>" <?= $selectedType === $tp->value ? 'selected' : '' ?>>
                        <?= e($tp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-has-costs"><?= _e('cmdb.contracts.index.filter_costs_label') ?></label>
            <select id="filter-has-costs" name="has_costs" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('cmdb.contracts.index.filter_costs_all') ?></option>
                <option value="1" <?= $selectedHasCosts === '1' ? 'selected' : '' ?>><?= _e('cmdb.contracts.index.filter_costs_yes') ?></option>
                <option value="0" <?= $selectedHasCosts === '0' ? 'selected' : '' ?>><?= _e('cmdb.contracts.index.filter_costs_no') ?></option>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
            <?php if ($selectedStatus !== '' || $selectedType !== '' || $selectedHasCosts !== '' || $searchQuery !== ''): ?>
                <a href="/contracts" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.contracts.index.col_number') ?></th>
                    <th><?= _e('cmdb.contracts.index.col_title_partner') ?></th>
                    <th><?= _e('cmdb.contracts.index.col_type') ?></th>
                    <?php if ($showCostColumn): ?>
                        <th><?= _e('cmdb.contracts.index.col_costs') ?></th>
                    <?php endif; ?>
                    <th><?= _e('cmdb.contracts.index.col_end_date') ?></th>
                    <th><?= _e('cmdb.contracts.index.col_deadline_monitor') ?></th>
                    <th><?= _e('cmdb.contracts.index.col_assets_licenses') ?></th>
                    <th><?= _e('cmdb.contracts.index.col_status') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contracts)): ?>
                    <tr>
                        <td colspan="<?= (int) $totalCols ?>" class="empty-cell"><?= _e('cmdb.contracts.index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($contracts as $contract): ?>
                        <?php
                        $daysLeft = $contract->getDaysUntilCancellationDeadline();
                        $light = $contract->getTrafficLightStatus();
                        $intervalKey = match ($contract->costInterval) {
                            'monthly' => 'cmdb.contracts.index.interval_monthly',
                            'yearly'  => 'cmdb.contracts.index.interval_yearly',
                            default   => 'cmdb.contracts.index.interval_one_time',
                        };
                        ?>
                        <tr>
                            <td>
                                <a href="/contracts/<?= (int) $contract->id ?>" class="text-mono text-bold">
                                    <?= e($contract->contractNumber) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/contracts/<?= (int) $contract->id ?>" class="text-bold">
                                    <?= e($contract->title) ?>
                                </a>
                                <div>
                                    <small class="text-muted">
                                        <?= _e('cmdb.contracts.index.vendor_prefix', ['vendor' => $contract->vendorName]) ?>
                                        <?php if ($contract->costCenter): ?>
                                            &bull; <?= _e('cmdb.contracts.index.cost_center_prefix', ['cost_center' => $contract->costCenter]) ?>
                                        <?php endif; ?>
                                    </small>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                                    <?= e($contract->contractType->label()) ?>
                                </span>
                            </td>
                            <?php if ($showCostColumn): ?>
                                <td>
                                    <?php if (!$contract->hasCosts): ?>
                                        <span class="badge badge-neutral"><?= _e('cmdb.contracts.index.cost_free_label') ?></span>
                                    <?php elseif ($contract->costAmount !== null): ?>
                                        <strong><?= e(format_currency($contract->costAmount)) ?></strong>
                                        <small class="text-muted">/ <?= _e($intervalKey) ?></small>
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?= e(format_date($contract->endDate)) ?>
                                    <?php if ($contract->autoRenewalMonths > 0): ?>
                                        <div><small class="text-muted"><?= _e('cmdb.contracts.index.auto_renewal_short', ['months' => (int) $contract->autoRenewalMonths]) ?></small></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('cmdb.common.label_unlimited') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($contract->endDate): ?>
                                    <?php if ($light === 'red'): ?>
                                        <span class="badge badge-danger">
                                            <?= $daysLeft <= 0 ? _e('cmdb.contracts.index.deadline_expired') : _e('cmdb.contracts.index.deadline_days_left', ['days' => (int) $daysLeft]) ?>
                                        </span>
                                    <?php elseif ($light === 'yellow'): ?>
                                        <span class="badge badge-warning">
                                            <?= _e('cmdb.contracts.index.deadline_days_left', ['days' => (int) $daysLeft]) ?>
                                        </span>
                                    <?php elseif ($light === 'green'): ?>
                                        <span class="badge badge-success">
                                            <?= _e('cmdb.contracts.index.deadline_days_period', ['days' => (int) $daysLeft]) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">–</span>
                                    <?php endif; ?>
                                    <div><small class="text-muted"><?= _e('cmdb.contracts.index.deadline_date_prefix', ['date' => format_date($contract->getCancellationDeadline())]) ?></small></div>
                                <?php else: ?>
                                    <small class="text-muted"><?= _e('cmdb.contracts.index.no_deadline') ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="cell-nowrap">
                                <span class="badge badge-neutral" title="<?= _e('cmdb.contracts.index.linked_cis_title') ?>">
                                    <?= svg_icon('database') ?> <?= (int) $contract->linkedAssetCount ?>
                                </span>
                                <span class="badge badge-neutral" title="<?= _e('cmdb.contracts.index.linked_licenses_title') ?>">
                                    <?= svg_icon('shield') ?> <?= (int) $contract->linkedLicenseCount ?>
                                </span>
                                <span class="badge badge-neutral" title="<?= _e('cmdb.contracts.index.linked_docs_title') ?>">
                                    <?= svg_icon('paperclip') ?> <?= (int) $contract->attachmentCount ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($contract->status->badgeClass()) ?>">
                                    <?= e($contract->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($contracts); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
