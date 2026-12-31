<?php
declare(strict_types=1);
/**
 * @var \App\Models\Contract $contract
 * @var list<array<string, mixed>> $linkedAssets
 * @var list<\App\Models\SoftwareLicense> $linkedLicenses
 * @var list<\App\Models\ConfigurationItem> $allCis
 * @var list<\App\Models\ContractAttachment> $attachments
 * @var list<\App\Models\ContractPolicyViolation> $openViolations
 * @var list<\App\Enums\ContractDocumentCategory> $documentCategories
 */
$attachments = $attachments ?? [];
$openViolations = $openViolations ?? [];
$documentCategories = $documentCategories ?? \App\Enums\ContractDocumentCategory::cases();

$daysLeft = $contract->getDaysUntilCancellationDeadline();
$light = $contract->getTrafficLightStatus();
$deadline = $contract->getCancellationDeadline();
$intervalKey = match ($contract->costInterval) {
    'monthly' => 'cmdb.contracts.index.interval_monthly',
    'yearly'  => 'cmdb.contracts.index.interval_yearly',
    default   => 'cmdb.contracts.index.interval_one_time',
};

$isRevisorUser = is_revisor();
$canEditContract = !$isRevisorUser && \App\Core\Session::hasPermission('contract.edit');
$canDeleteContract = !$isRevisorUser && \App\Core\Session::hasPermission('contract.delete');
$canDeleteAttachment = !$isRevisorUser && (\App\Core\Session::hasPermission('contract.manage') || \App\Core\Session::hasPermission('contract.delete'));

$hasCriticalViolation = false;
foreach ($openViolations as $v) {
    if ($v->ruleSeverity === \App\Enums\ContractPolicySeverity::CRITICAL) {
        $hasCriticalViolation = true;
        break;
    }
}
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.contracts.show.btn_back') ?></a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canDeleteContract): ?>
            <form method="post" action="/contracts/<?= (int) $contract->id ?>/delete" data-confirm="<?= _e('cmdb.contracts.show.confirm_delete_msg') ?>" data-confirm-title="<?= _e('cmdb.contracts.show.confirm_delete_title') ?>" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> <?= _e('cmdb.common.btn_delete') ?>
                </button>
            </form>
        <?php endif; ?>
        <?php if ($canEditContract): ?>
            <a href="/contracts/<?= (int) $contract->id ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> <?= _e('cmdb.common.btn_edit') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($openViolations)): ?>
    <div class="card mb-lg contract-health-card <?= $hasCriticalViolation ? 'contract-health-card-critical' : '' ?>">
        <div class="card-header flex-between">
            <h3><?= svg_icon('shield-check') ?> <?= _e('cmdb.contracts.show.policy_alerts_heading', ['count' => count($openViolations)]) ?></h3>
            <a href="/contracts/health" class="btn btn-outline btn-xs"><?= _e('cmdb.contracts.show.btn_open_health') ?></a>
        </div>
        <div class="card-body">
            <ul class="contract-violation-list">
                <?php foreach ($openViolations as $v): ?>
                    <li class="contract-violation-item">
                        <span class="badge <?= e($v->ruleSeverity->badgeClass()) ?>"><?= e($v->ruleSeverity->label()) ?></span>
                        <div>
                            <strong><?= e($v->ruleName) ?></strong>
                            <div><small class="text-muted"><?= e($v->violationMessage) ?></small></div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted text-mono"><?= e($contract->contractNumber) ?></div>
            </div>
            <span class="badge <?= e($contract->status->badgeClass()) ?>">
                <?= e($contract->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt><?= _e('cmdb.contracts.show.meta_type') ?></dt>
                <dd>
                    <span class="badge <?= e($contract->contractType->badgeClass()) ?>">
                        <?= e($contract->contractType->label()) ?>
                    </span>
                </dd>

                <dt><?= _e('cmdb.contracts.show.meta_vendor') ?></dt>
                <dd class="text-bold"><?= e($contract->vendorName) ?></dd>

                <?php if ($contract->hasCosts): ?>
                    <dt><?= _e('cmdb.contracts.show.meta_costs') ?></dt>
                    <dd>
                        <?php if ($contract->costAmount !== null): ?>
                            <strong><?= e(format_currency($contract->costAmount)) ?></strong>
                            <small class="text-muted">/ <?= _e($intervalKey) ?></small>
                        <?php else: ?>
                            <span class="text-muted">–</span>
                        <?php endif; ?>
                    </dd>
                <?php endif; ?>

                <dt><?= _e('cmdb.contracts.show.meta_cost_center') ?></dt>
                <dd class="text-mono"><?= e($contract->costCenter ?? '–') ?></dd>

                <dt><?= _e('cmdb.contracts.show.meta_responsible') ?></dt>
                <dd><?= e($contract->responsibleUserName ?? __('cmdb.common.unknown')) ?></dd>

                <dt><?= _e('cmdb.contracts.show.meta_start_date') ?></dt>
                <dd><?= e(format_date($contract->startDate)) ?></dd>

                <dt><?= _e('cmdb.contracts.show.meta_end_date') ?></dt>
                <dd>
                    <?= $contract->endDate ? e(format_date($contract->endDate)) : '<span class="text-muted">' . _e('cmdb.common.label_unlimited') . '</span>' ?>
                </dd>

                <dt><?= _e('cmdb.contracts.show.meta_cancel_period') ?></dt>
                <dd><?= _e('cmdb.contracts.show.days_value', ['days' => (int) $contract->cancellationPeriodDays]) ?></dd>

                <dt><?= _e('cmdb.contracts.show.meta_auto_renewal') ?></dt>
                <dd>
                    <?= $contract->autoRenewalMonths > 0 ? _e('cmdb.contracts.show.months_value', ['months' => (int) $contract->autoRenewalMonths]) : _e('cmdb.contracts.show.auto_renewal_none') ?>
                </dd>

                <dt><?= _e('cmdb.contracts.show.meta_created_at') ?></dt>
                <dd><?= e(format_datetime($contract->createdAt)) ?></dd>
            </dl>

            <?php if (!empty($contract->notes)): ?>
                <hr class="section-divider">
                <h4><?= _e('cmdb.contracts.show.notes_heading') ?></h4>
                <p class="text-muted mb-none"><?= nl2br(e($contract->notes)) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.contracts.show.monitor_title') ?></h3>
        </div>
        <div class="card-body">
            <?php if ($light === 'gray'): ?>
                <div class="contract-traffic-box">
                    <div class="contract-traffic-header text-muted">
                        <?= svg_icon('clock') ?>
                        <h4><?= _e('cmdb.contracts.show.traffic_gray_inactive', ['status' => $contract->status->label()]) ?></h4>
                    </div>
                    <?php if ($contract->endDate): ?>
                        <p class="mb-none">
                            <small class="text-muted">
                                <?= _e('cmdb.contracts.show.deadline_detail_prefix') ?> <strong><?= e(format_date($deadline)) ?></strong> <?= _e('cmdb.contracts.show.deadline_detail_suffix', [
                                    'end_date' => format_date($contract->endDate),
                                    'days'     => (int) $contract->cancellationPeriodDays,
                                ]) ?>
                            </small>
                        </p>
                    <?php endif; ?>
                </div>
            <?php elseif ($contract->endDate): ?>
                <?php
                $trafficClass = $light === 'red' ? 'contract-traffic-red' : ($light === 'yellow' ? 'contract-traffic-yellow' : 'contract-traffic-green');
                $textColorClass = $light === 'red' ? 'text-danger' : ($light === 'yellow' ? 'text-warning' : 'text-success');
                ?>
                <div class="contract-traffic-box <?= $trafficClass ?>">
                    <div class="contract-traffic-header <?= $textColorClass ?>">
                        <?php if ($light === 'red'): ?>
                            <?= svg_icon('alert-octagon') ?>
                        <?php elseif ($light === 'yellow'): ?>
                            <?= svg_icon('alert-triangle') ?>
                        <?php else: ?>
                            <?= svg_icon('check-circle') ?>
                        <?php endif; ?>
                        <h4>
                            <?php if ($light === 'red'): ?>
                                <?= $daysLeft <= 0 ? _e('cmdb.contracts.show.traffic_red_expired') : _e('cmdb.contracts.show.traffic_red_days', ['days' => (int) $daysLeft]) ?>
                            <?php elseif ($light === 'yellow'): ?>
                                <?= _e('cmdb.contracts.show.traffic_yellow_days', ['days' => (int) $daysLeft]) ?>
                            <?php else: ?>
                                <?= _e('cmdb.contracts.show.traffic_green_days', ['days' => (int) $daysLeft]) ?>
                            <?php endif; ?>
                        </h4>
                    </div>
                    <p class="mb-none">
                        <small class="text-muted">
                            <?= _e('cmdb.contracts.show.deadline_detail_prefix') ?> <strong><?= e(format_date($deadline)) ?></strong> <?= _e('cmdb.contracts.show.deadline_detail_suffix', [
                                'end_date' => format_date($contract->endDate),
                                'days'     => (int) $contract->cancellationPeriodDays,
                            ]) ?>
                        </small>
                    </p>
                </div>

                <ul class="contract-timeline-list">
                    <li>
                        <strong><?= _e('cmdb.contracts.show.warn_90_label') ?></strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 90 ? 'badge-warning' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 90 ? _e('cmdb.contracts.show.warn_active') : _e('cmdb.contracts.show.warn_pending') ?>
                        </span>
                    </li>
                    <li>
                        <strong><?= _e('cmdb.contracts.show.warn_60_label') ?></strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 60 ? 'badge-warning' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 60 ? _e('cmdb.contracts.show.warn_active') : _e('cmdb.contracts.show.warn_pending') ?>
                        </span>
                    </li>
                    <li>
                        <strong><?= _e('cmdb.contracts.show.warn_30_label') ?></strong>
                        <span class="badge <?= $daysLeft !== null && $daysLeft <= 30 ? 'badge-danger' : 'badge-neutral' ?>">
                            <?= $daysLeft !== null && $daysLeft <= 30 ? _e('cmdb.contracts.show.warn_critical') : _e('cmdb.contracts.show.warn_pending') ?>
                        </span>
                    </li>
                </ul>
            <?php else: ?>
                <div class="text-center text-muted">
                    <span class="text-success"><?= svg_icon('check-circle') ?></span>
                    <p class="mb-none"><?= _e('cmdb.contracts.show.unlimited_notice') ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="contract_attachments">
    <div class="card-header flex-between">
        <h3><?= svg_icon('paperclip') ?> <?= _e('cmdb.contracts.attachments.heading', ['count' => count($attachments)]) ?></h3>
        <?php if ($canEditContract): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-upload-contract-attachment">
                <?= svg_icon('upload') ?> <?= _e('cmdb.contracts.attachments.btn_upload') ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.contracts.attachments.col_category') ?></th>
                    <th><?= _e('cmdb.contracts.attachments.col_filename') ?></th>
                    <th><?= _e('cmdb.contracts.attachments.col_size') ?></th>
                    <th><?= _e('cmdb.contracts.attachments.col_uploaded_by') ?></th>
                    <th><?= _e('cmdb.contracts.attachments.col_uploaded_at') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attachments)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell"><?= _e('cmdb.contracts.attachments.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attachments as $att): ?>
                        <tr>
                            <td>
                                <span class="badge <?= e($att->documentCategory->badgeClass()) ?>">
                                    <?= e($att->documentCategory->label()) ?>
                                </span>
                            </td>
                            <td>
                                <div class="text-bold" title="<?= e(__('cmdb.contracts.attachments.sha256_title', ['hash' => $att->sha256Hash])) ?>">
                                    <?= e($att->originalFilename) ?>
                                </div>
                                <?php if ($att->description !== null): ?>
                                    <div><small class="text-muted"><?= e($att->description) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td class="cell-nowrap text-mono"><?= e($att->formattedFileSize()) ?></td>
                            <td><?= e($att->uploadedByName ?? __('cmdb.common.unknown')) ?></td>
                            <td class="cell-nowrap"><?= e(format_datetime($att->createdAt)) ?></td>
                            <td class="text-right cell-nowrap">
                                <div class="table-actions">
                                    <a href="/contracts/<?= (int) $contract->id ?>/attachments/<?= (int) $att->id ?>/download" class="btn btn-outline btn-xs">
                                        <?= svg_icon('download') ?> <?= _e('cmdb.contracts.attachments.btn_download') ?>
                                    </a>
                                    <?php if ($canDeleteAttachment): ?>
                                        <form method="post" action="/contracts/<?= (int) $contract->id ?>/attachments/<?= (int) $att->id ?>/delete" class="inline-form" data-confirm="<?= _e('cmdb.contracts.attachments.confirm_delete_msg') ?>" data-confirm-title="<?= _e('cmdb.contracts.attachments.confirm_delete_title') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-link text-danger btn-xs p-none"><?= _e('cmdb.common.btn_delete') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($attachments);
    $tableFooterKey = 'contract_attachments';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="contract_linked_assets">
    <div class="card-header flex-between">
        <h3><?= _e('cmdb.contracts.show.linked_assets_heading', ['count' => count($linkedAssets)]) ?></h3>
        <?php if ($canEditContract): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-link-asset">
                <?= svg_icon('plus') ?> <?= _e('cmdb.contracts.show.btn_link_asset') ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.contracts.show.asset_col_ci_number') ?></th>
                    <th><?= _e('cmdb.contracts.show.asset_col_name') ?></th>
                    <th><?= _e('cmdb.contracts.show.asset_col_type') ?></th>
                    <th><?= _e('cmdb.contracts.show.asset_col_status') ?></th>
                    <th><?= _e('cmdb.contracts.show.asset_col_location') ?></th>
                    <th><?= _e('cmdb.contracts.show.asset_col_linked_at') ?></th>
                    <?php if ($canEditContract): ?>
                        <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedAssets)): ?>
                    <tr>
                        <td colspan="<?= $canEditContract ? 7 : 6 ?>" class="empty-cell"><?= _e('cmdb.contracts.show.linked_assets_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedAssets as $asset): ?>
                        <?php
                        $assetTypeRaw = (string) ($asset['type'] ?? '');
                        $assetTypeLabel = \App\Models\CustomCiType::resolveOptional($assetTypeRaw)?->label() ?? $assetTypeRaw;
                        $assetStatusRaw = (string) ($asset['status'] ?? '');
                        $assetStatusLabel = \App\Enums\CiStatus::tryFrom($assetStatusRaw)?->label() ?? $assetStatusRaw;
                        ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $asset['id'] ?>" class="text-mono text-bold">
                                    <?= e((string) $asset['ci_number']) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/cmdb/<?= (int) $asset['id'] ?>" class="text-bold">
                                    <?= e((string) $asset['name']) ?>
                                </a>
                            </td>
                            <td><?= e($assetTypeLabel) ?></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($assetStatusLabel) ?></span>
                            </td>
                            <td><?= e((string) ($asset['location'] ?? '–')) ?></td>
                            <td><?= e(format_datetime(new \DateTimeImmutable((string) $asset['linked_at']))) ?></td>
                            <?php if ($canEditContract): ?>
                                <td class="text-right">
                                    <form method="post" action="/contracts/<?= (int) $contract->id ?>/unlink-ci" class="inline-form" data-confirm="<?= _e('cmdb.contracts.show.confirm_unlink_msg') ?>" data-confirm-title="<?= _e('cmdb.contracts.show.confirm_unlink_title') ?>">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="ci_item_id" value="<?= (int) $asset['id'] ?>">
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-none"><?= _e('cmdb.contracts.show.btn_unlink') ?></button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($linkedAssets);
    $tableFooterKey = 'contract_linked_assets';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="contract_linked_licenses">
    <div class="card-header flex-between">
        <h3><?= _e('cmdb.contracts.show.linked_licenses_heading', ['count' => count($linkedLicenses)]) ?></h3>
        <?php if (!$isRevisorUser && \App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-outline btn-sm">
                <?= svg_icon('plus') ?> <?= _e('cmdb.contracts.show.btn_new_license_pool') ?>
            </a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.contracts.show.lic_col_name') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_publisher') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_model') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_total') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_assigned') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_utilization') ?></th>
                    <th><?= _e('cmdb.contracts.show.lic_col_status') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($linkedLicenses)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell"><?= _e('cmdb.contracts.show.linked_licenses_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($linkedLicenses as $lic): ?>
                        <?php $pct = (int) min(100, $lic->getUtilizationPercentage()); ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= (int) $lic->id ?>" class="text-bold">
                                    <?= e($lic->name) ?>
                                </a>
                            </td>
                            <td><?= e($lic->publisher) ?></td>
                            <td><?= e($lic->licenseModel->label()) ?></td>
                            <td><?= (int) $lic->totalQuantity ?></td>
                            <td><?= (int) $lic->assignedCount ?></td>
                            <td>
                                <div class="utilization-wrap">
                                    <div class="utilization-bar">
                                        <div class="utilization-fill <?= $lic->isOverbooked() ? 'utilization-fill-danger' : '' ?>" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="text-mono"><?= (int) $lic->getUtilizationPercentage() ?>%</span>
                                </div>
                            </td>
                            <td>
                                <?php if ($lic->isExpired()): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.licenses.index.status_expired') ?></span>
                                <?php elseif ($lic->isOverbooked()): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.contracts.show.status_underlicensed') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= _e('cmdb.contracts.show.status_compliant') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="/licenses/<?= (int) $lic->id ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($linkedLicenses);
    $tableFooterKey = 'contract_linked_licenses';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<?php if ($canEditContract): ?>
<div id="modal-upload-contract-attachment" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.contracts.attachments.modal_upload_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-upload-contract-attachment" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/contracts/<?= (int) $contract->id ?>/attachments" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="attachment_document_category"><?= _e('cmdb.contracts.attachments.field_category') ?></label>
                <select id="attachment_document_category" name="document_category" class="form-control" required>
                    <?php foreach ($documentCategories as $cat): ?>
                        <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="contract_attachment_file"><?= _e('cmdb.contracts.attachments.field_file') ?></label>
                <input type="file" id="contract_attachment_file" name="attachment" class="form-control" required>
                <small class="text-muted"><?= _e('cmdb.contracts.attachments.field_file_hint') ?></small>
            </div>

            <div class="form-group mb-none">
                <label for="contract_attachment_description"><?= _e('cmdb.contracts.attachments.field_description') ?></label>
                <input type="text" id="contract_attachment_description" name="description" class="form-control" maxlength="255" placeholder="<?= _e('cmdb.contracts.attachments.field_description_ph') ?>">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-upload-contract-attachment"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= svg_icon('upload') ?> <?= _e('cmdb.contracts.attachments.btn_submit_upload') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-link-asset" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.contracts.show.modal_link_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-link-asset" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/contracts/<?= (int) $contract->id ?>/link-ci" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="ci_item_id"><?= _e('cmdb.contracts.show.modal_link_label') ?></label>
                <select id="ci_item_id" name="ci_item_id" class="form-control" required>
                    <option value=""><?= _e('cmdb.contracts.show.modal_link_placeholder') ?></option>
                    <?php foreach ($allCis as $c): ?>
                        <option value="<?= (int) $c->id ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-link-asset"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.contracts.show.btn_link_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
