<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Models\CiRelationship> $relationships
 * @var list<\App\Models\ConfigurationItem> $allCis
 * @var list<\App\Enums\CiRelationType> $relationTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 * @var bool|null $isContractModuleActive
 * @var list<\App\Models\Contract>|null $linkedContracts
 * @var list<\App\Models\LicenseAssignment>|null $assignedLicenses
 * @var \App\Models\AssetDisposal|null $disposal
 */
$isContractModuleActive = $isContractModuleActive ?? false;
$linkedContracts = $linkedContracts ?? [];
$assignedLicenses = $assignedLicenses ?? [];
$disposal = $disposal ?? null;
$isChangeModuleActive = $isChangeModuleActive ?? false;
$canViewChanges = $canViewChanges ?? false;
$linkedChanges = $linkedChanges ?? [];
$isVulnModuleActive = $isVulnModuleActive ?? false;
$canManageSbom = $canManageSbom ?? false;
$canViewVulnerabilities = $canViewVulnerabilities ?? false;
$softwareComponents = $softwareComponents ?? [];
$openVulnerabilities = $openVulnerabilities ?? [];
$securityCriticalities = $securityCriticalities ?? [];
$networkExposures = $networkExposures ?? [];
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
$ciAttributes = $ci->attributes ?? [];
$templatesJson = json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$attributesJson = json_encode($ciAttributes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$syncStatusEnum = $ci->syncStatus !== null ? \App\Enums\CmdbSyncStatus::tryFrom($ci->syncStatus) : null;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
            <a href="/cmdb" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.show.btn_back_inventory') ?></a>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('cmdb.topology_view')): ?>
            <a href="/cmdb/<?= (int) $ci->id ?>/topology" class="btn btn-secondary btn-sm">
                <?= _e('cmdb.show.btn_topology_impact') ?>
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.drift_view') || \App\Core\Session::hasPermission('cmdb.drift_manage')): ?>
            <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">
                <?= _e('cmdb.common.btn_drifts') ?>
            </a>
        <?php endif; ?>
        <?php
        $canEditCi = !is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'));
        $isContractModuleActive = is_module_enabled(\App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);
        ?>
        <?php if ($disposal === null && $isContractModuleActive && !is_revisor() && \App\Core\Session::hasPermission('asset.dispose')): ?>
            <button type="button" class="btn btn-outline text-danger btn-sm" data-modal-open="modal-dispose-asset">
                <?= svg_icon('trash') ?> <?= _e('cmdb.show.btn_dispose') ?>
            </button>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view')): ?>
            <a href="/cmdb/scan/<?= e(rawurlencode($ci->assetTag ?: $ci->ciNumber)) ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('smartphone') ?> <?= _e('cmdb.show.btn_mobile_view') ?>
            </a>
        <?php endif; ?>
        <?php if (!empty($ci->externalUrl)): ?>
            <a href="<?= safe_href($ci->externalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                <?= svg_icon('link') ?> <?= _e('cmdb.show.btn_open_external') ?>
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('cmdb.view')): ?>
            <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-sm">
                <?= svg_icon('tag') ?> <?= _e('cmdb.common.btn_print_label') ?>
            </a>
        <?php endif; ?>
        <?php if ($canEditCi): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-edit-ci">
                <?= svg_icon('edit') ?> <?= _e('cmdb.common.btn_edit') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($disposal !== null): ?>
    <div class="card cmdb-disposal-card mb-lg">
        <div class="card-body">
            <div class="action-group mb-lg">
                <span class="badge badge-neutral"><?= svg_icon('shield') ?> <?= _e('cmdb.show.disposal_badge') ?></span>
                <strong class="text-danger"><?= _e('cmdb.show.disposal_notice') ?></strong>
            </div>
            <dl class="meta-list">
                <dt><?= _e('cmdb.show.disposal_company') ?></dt>
                <dd class="text-bold"><?= e($disposal->disposalCompany) ?></dd>

                <dt><?= _e('cmdb.show.disposal_cert') ?></dt>
                <dd class="text-mono"><?= e($disposal->certificateNumber) ?></dd>

                <dt><?= _e('cmdb.show.disposal_level') ?></dt>
                <dd><span class="badge badge-neutral"><?= e($disposal->securityLevel) ?></span> <?= _e('cmdb.show.disposal_din_suffix') ?></dd>

                <dt><?= _e('cmdb.show.disposal_date') ?></dt>
                <dd><?= e(format_date($disposal->disposalDate)) ?></dd>

                <dt><?= _e('cmdb.show.disposal_by') ?></dt>
                <dd><?= e($disposal->disposedByName ?? __('cmdb.common.user_fallback_id', ['id' => (int) $disposal->disposedByUserId])) ?></dd>
            </dl>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted text-mono"><?= e($ci->ciNumber) ?></div>
                <?php if (!empty($ci->externalSource)): ?>
                    <div class="action-group">
                        <span class="badge badge-info">
                            <?= _e('cmdb.show.federated_badge', [
                                'source' => strtoupper($ci->externalSource),
                                'id'     => (string) $ci->externalId,
                            ]) ?>
                        </span>
                        <span class="badge badge-neutral">
                            <?= _e('cmdb.show.sync_status_badge', [
                                'status' => $syncStatusEnum?->label() ?? ($ci->syncStatus ?? __('cmdb.common.synced_default')),
                            ]) ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <span class="badge <?= e($ci->status->badgeClass()) ?>">
                <?= e($ci->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt><?= _e('cmdb.show.meta_type') ?></dt>
                <dd><?= e($ci->type->label()) ?></dd>

                <dt><?= _e('cmdb.show.meta_asset_tag') ?></dt>
                <dd class="text-mono text-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt><?= _e('cmdb.show.meta_barcode') ?></dt>
                <dd class="text-mono"><?= e($ci->barcodeData ?? '–') ?></dd>

                <dt><?= _e('cmdb.show.meta_ip') ?></dt>
                <dd><code><?= e($ci->ipAddress ?? '–') ?></code></dd>

                <dt><?= _e('cmdb.show.meta_location') ?></dt>
                <dd><?= e($ci->location ?? '–') ?></dd>

                <dt><?= _e('cmdb.show.meta_security_criticality') ?></dt>
                <dd><span class="badge <?= e($ci->securityCriticality->badgeClass()) ?>"><?= e($ci->securityCriticality->label()) ?></span></dd>

                <dt><?= _e('cmdb.show.meta_network_exposure') ?></dt>
                <dd><span class="badge <?= e($ci->networkExposure->badgeClass()) ?>"><?= e($ci->networkExposure->label()) ?></span></dd>

                <dt><?= _e('cmdb.show.meta_access_control') ?></dt>
                <dd><span class="badge <?= e($ci->accessControlStatus->badgeClass()) ?>"><?= e($ci->accessControlStatus->label()) ?></span></dd>

                <dt><?= _e('cmdb.show.meta_business_owner') ?></dt>
                <dd><?= e($ci->getFachverantwortlicherLabel()) ?></dd>

                <dt><?= _e('cmdb.show.meta_technical_owner') ?></dt>
                <dd><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></dd>

                <dt><?= _e('cmdb.show.meta_access_manager') ?></dt>
                <dd><?= e($ci->getBerechtigungsmanagerLabel()) ?></dd>

                <dt><?= _e('cmdb.show.meta_source') ?></dt>
                <dd><?= e($ci->discoverySource ?? __('cmdb.common.manual_source')) ?></dd>

                <dt><?= _e('cmdb.show.meta_last_sync') ?></dt>
                <dd><?= $ci->lastDiscoverySyncAt ? e(format_datetime($ci->lastDiscoverySyncAt)) : '–' ?></dd>

                <dt><?= _e('cmdb.show.meta_created') ?></dt>
                <dd><?= e(format_datetime($ci->createdAt)) ?></dd>

                <dt><?= _e('cmdb.show.meta_updated') ?></dt>
                <dd><?= e(format_datetime($ci->updatedAt)) ?></dd>
            </dl>

            <?php if (!empty($ci->attributes)): ?>
                <hr class="section-divider">
                <div class="flex-between mb-lg">
                    <h4 class="mt-none mb-none"><?= _e('cmdb.show.attributes_heading', ['type' => $ci->type->label()]) ?></h4>
                    <?php if ($canEditCi): ?>
                        <button type="button" class="btn btn-link btn-sm p-none" data-modal-open="modal-edit-ci"><?= _e('cmdb.common.btn_edit') ?></button>
                    <?php endif; ?>
                </div>
                <?php
                $currentTemplate = $typeTemplates[$ci->type->value] ?? null;
                $templateFields = $currentTemplate?->fields ?? [];
                $templateKeys = [];
                ?>
                <dl class="meta-list">
                    <?php foreach ($templateFields as $field): ?>
                        <?php
                        $templateKeys[$field->key] = true;
                        if (!array_key_exists($field->key, $ci->attributes)) {
                            continue;
                        }
                        $val = $ci->attributes[$field->key];
                        ?>
                        <dt><?= e($field->label) ?>:</dt>
                        <dd>
                            <?php if ($field->type === \App\Enums\CustomFieldType::CHECKBOX): ?>
                                <span class="badge <?= !empty($val) ? 'badge-primary' : 'badge-neutral' ?>">
                                    <?= !empty($val) ? _e('cmdb.common.yes') : _e('cmdb.common.no') ?>
                                </span>
                            <?php elseif ($field->type === \App\Enums\CustomFieldType::DATE && is_string($val) && $val !== ''): ?>
                                <?= e(format_date(new \DateTimeImmutable($val))) ?>
                            <?php else: ?>
                                <strong><?= e(is_scalar($val) ? (string) $val : (string) json_encode($val, JSON_UNESCAPED_UNICODE)) ?></strong>
                            <?php endif; ?>
                        </dd>
                    <?php endforeach; ?>
                </dl>

                <?php
                $extraAttributes = [];
                foreach ($ci->attributes as $k => $v) {
                    if (!isset($templateKeys[$k])) {
                        $extraAttributes[$k] = $v;
                    }
                }
                ?>
                <?php if (!empty($extraAttributes)): ?>
                    <details class="cmdb-extra-details">
                        <summary><?= _e('cmdb.show.extra_attributes_count', ['count' => count($extraAttributes)]) ?></summary>
                        <pre class="cmdb-json-pre"><code><?= e((string) json_encode($extraAttributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></code></pre>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canEditCi && $disposal === null): ?>
    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.show.status_card_title') ?></h3>
        </div>
        <div class="card-body">
            <form method="post" action="/cmdb/<?= (int) $ci->id ?>/status" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group mb-none">
                    <label for="status"><?= _e('cmdb.show.status_new_label') ?></label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $ci->status === $st ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="reason"><?= _e('cmdb.show.status_reason_label') ?></label>
                    <input type="text" id="reason" name="reason" class="form-control" placeholder="<?= _e('cmdb.show.status_reason_ph') ?>">
                </div>

                <div>
                    <button type="submit" class="btn btn-secondary btn-sm"><?= _e('cmdb.common.btn_save') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= _e('cmdb.show.relations_title') ?></h3>
        <?php if ($canEditCi): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-add-relation">
                <?= svg_icon('plus') ?> <?= _e('cmdb.show.btn_add_relation') ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.show.rel_col_parent') ?></th>
                    <th><?= _e('cmdb.show.rel_col_type') ?></th>
                    <th><?= _e('cmdb.show.rel_col_child') ?></th>
                    <th><?= _e('cmdb.show.rel_col_created') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($relationships)): ?>
                    <tr>
                        <td colspan="4" class="empty-cell"><?= _e('cmdb.show.rel_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($relationships as $rel): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $rel->parentCiId ?>" class="text-bold">
                                    <?= e($rel->parentCiNumber) ?> (<?= e($rel->parentCiName) ?>)
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($rel->relationType->label()) ?></span>
                            </td>
                            <td>
                                <a href="/cmdb/<?= (int) $rel->childCiId ?>" class="text-bold">
                                    <?= e($rel->childCiNumber) ?> (<?= e($rel->childCiName) ?>)
                                </a>
                            </td>
                            <td><?= e(format_datetime($rel->createdAt)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($isContractModuleActive) && (!empty($canViewContracts) || !empty($canViewLicenses))): ?>
    <div class="card mb-lg">
        <div class="card-header flex-between">
            <h3><?= _e('cmdb.show.contracts_licenses_title') ?></h3>
            <div class="action-group">
                <?php if (!empty($canViewContracts)): ?>
                    <a href="/contracts" class="btn btn-outline btn-xs"><?= _e('cmdb.show.btn_all_contracts') ?></a>
                <?php endif; ?>
                <?php if (!empty($canViewLicenses)): ?>
                    <a href="/licenses" class="btn btn-outline btn-xs"><?= _e('cmdb.show.btn_license_management') ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <?php if (!empty($canViewContracts)): ?>
            <h4><?= _e('cmdb.show.linked_contracts_heading', ['count' => count($linkedContracts)]) ?></h4>
            <div class="table-responsive mb-lg">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.show.contract_col_number') ?></th>
                            <th><?= _e('cmdb.show.contract_col_title') ?></th>
                            <th><?= _e('cmdb.show.contract_col_type') ?></th>
                            <th><?= _e('cmdb.show.contract_col_vendor') ?></th>
                            <th><?= _e('cmdb.show.contract_col_end_date') ?></th>
                            <th><?= _e('cmdb.show.contract_col_status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($linkedContracts)): ?>
                            <tr><td colspan="6" class="empty-cell"><?= _e('cmdb.show.linked_contracts_empty') ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($linkedContracts as $c): ?>
                                <tr>
                                    <td><a href="/contracts/<?= (int) $c->id ?>" class="text-mono text-bold"><?= e($c->contractNumber) ?></a></td>
                                    <td><a href="/contracts/<?= (int) $c->id ?>"><?= e($c->title) ?></a></td>
                                    <td><span class="badge <?= e($c->contractType->badgeClass()) ?>"><?= e($c->contractType->label()) ?></span></td>
                                    <td><?= e($c->vendorName) ?></td>
                                    <td><?= $c->endDate ? e(format_date($c->endDate)) : _e('cmdb.common.label_unlimited') ?></td>
                                    <td><span class="badge <?= e($c->status->badgeClass()) ?>"><?= e($c->status->label()) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php if (!empty($canViewLicenses)): ?>
            <h4><?= _e('cmdb.show.assigned_licenses_heading', ['count' => count($assignedLicenses)]) ?></h4>
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.show.license_col_software') ?></th>
                            <th><?= _e('cmdb.show.license_col_assigned_at') ?></th>
                            <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignedLicenses)): ?>
                            <tr><td colspan="3" class="empty-cell"><?= _e('cmdb.show.assigned_licenses_empty') ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($assignedLicenses as $lic): ?>
                                <tr>
                                    <td><a href="/licenses/<?= (int) $lic->licenseId ?>" class="text-bold"><?= e($lic->licenseName ?? __('cmdb.common.license_fallback_id', ['id' => (int) $lic->licenseId])) ?></a></td>
                                    <td><?= e(format_datetime($lic->assignedAt)) ?></td>
                                    <td class="text-right"><a href="/licenses/<?= (int) $lic->licenseId ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.show.btn_open_license_pool') ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (is_module_enabled(\App\Enums\SystemModule::TICKETING)): ?>
    <?php $recentTickets = $recentTickets ?? []; ?>
    <div class="card mb-lg" id="ci-recent-tickets">
        <div class="card-header flex-between">
            <h3><?= svg_icon('ticket') ?> <?= _e('cmdb.show.linked_tickets_title', ['count' => count($recentTickets)]) ?></h3>
            <div class="action-group">
                <?php if (\App\Core\Session::hasPermission('ticket.create')): ?>
                    <a href="/tickets/create-incident?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-xs"><?= svg_icon('plus') ?> <?= _e('cmdb.show.btn_report_incident_ci') ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.show.ticket_col_number') ?></th>
                        <th><?= _e('cmdb.show.ticket_col_title') ?></th>
                        <th><?= _e('cmdb.show.ticket_col_type') ?></th>
                        <th><?= _e('cmdb.show.ticket_col_status') ?></th>
                        <th><?= _e('cmdb.show.ticket_col_created') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentTickets)): ?>
                        <tr><td colspan="5" class="empty-cell"><?= _e('cmdb.show.linked_tickets_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($recentTickets as $rt): ?>
                            <?php
                            $rtStatus = \App\Enums\TicketStatus::tryFrom((string) ($rt['status'] ?? ''));
                            $rtType   = \App\Enums\TicketType::tryFrom((string) ($rt['type'] ?? ''));
                            $rtCreatedRaw = (string) ($rt['created_at'] ?? '');
                            $rtCreatedFormatted = '–';
                            if ($rtCreatedRaw !== '') {
                                try {
                                    $rtCreatedFormatted = format_datetime(new \DateTimeImmutable($rtCreatedRaw, new \DateTimeZone('UTC')));
                                } catch (\Throwable) {
                                    $rtCreatedFormatted = substr($rtCreatedRaw, 0, 16);
                                }
                            }
                            ?>
                            <tr>
                                <td><a href="/tickets/<?= (int) ($rt['id'] ?? 0) ?>" class="text-mono text-bold"><?= e((string) ($rt['ticket_number'] ?? ('#' . ($rt['id'] ?? 0)))) ?></a></td>
                                <td><a href="/tickets/<?= (int) ($rt['id'] ?? 0) ?>"><?= e((string) ($rt['title'] ?? '')) ?></a></td>
                                <td>
                                    <?php if ($rtType !== null): ?>
                                        <span class="badge badge-neutral"><?= e($rtType->label()) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted text-sm"><?= e((string) ($rt['type'] ?? '–')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($rtStatus !== null): ?>
                                        <span class="badge <?= e($rtStatus->badgeClass()) ?>"><?= e($rtStatus->label()) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= e((string) ($rt['status'] ?? '–')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-sm text-mono"><?= e($rtCreatedFormatted) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($canViewChanges)): ?>
    <div class="card mb-lg" id="ci-linked-changes">
        <div class="card-header flex-between">
            <h3><?= svg_icon('git-branch') ?> <?= _e('cmdb.show.linked_changes_title', ['count' => count($linkedChanges)]) ?></h3>
            <div class="action-group">
                <a href="/changes" class="btn btn-outline btn-xs"><?= _e('cmdb.show.btn_all_changes') ?></a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.show.change_col_number') ?></th>
                        <th><?= _e('cmdb.show.change_col_title') ?></th>
                        <th><?= _e('cmdb.show.change_col_category') ?></th>
                        <th><?= _e('cmdb.show.change_col_phase') ?></th>
                        <th><?= _e('cmdb.show.change_col_window') ?></th>
                        <th><?= _e('cmdb.show.change_col_outcome') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($linkedChanges)): ?>
                        <tr><td colspan="6" class="empty-cell"><?= _e('cmdb.show.linked_changes_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($linkedChanges as $chg): ?>
                            <tr>
                                <td><a href="/changes/<?= (int) $chg->id ?>" class="text-mono text-bold"><?= e($chg->changeNumber) ?></a></td>
                                <td><a href="/changes/<?= (int) $chg->id ?>"><?= e($chg->title) ?></a></td>
                                <td><span class="badge <?= e($chg->changeCategory->badgeClass()) ?>"><?= e($chg->changeCategory->label()) ?></span></td>
                                <td><span class="badge <?= e($chg->changePhase->badgeClass()) ?>"><?= e($chg->changePhase->label()) ?></span></td>
                                <td class="text-sm">
                                    <?= e(format_datetime($chg->plannedStartAt)) ?> – <?= e(format_datetime($chg->plannedEndAt)) ?>
                                </td>
                                <td>
                                    <?php if ($chg->outcome !== null): ?>
                                        <span class="badge <?= e($chg->outcome->badgeClass()) ?>"><?= e($chg->outcome->label()) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted text-sm">–</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg" id="ci-security-sbom">
    <div class="card-header flex-between">
        <h3><?= svg_icon('shield-check') ?> <?= _e('cmdb.show.security_sbom_title') ?></h3>
        <div class="action-group">
            <?php if ($canViewVulnerabilities): ?>
                <a href="<?= safe_href('/vulnerabilities?ci_id=' . (int) $ci->id) ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.show.btn_open_vuln_cockpit') ?></a>
            <?php endif; ?>
            <?php if (!empty($canSyncCiOsv)): ?>
                <form method="post" action="<?= safe_href('/cmdb/' . (int) $ci->id . '/sbom/osv-sync') ?>" class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-outline btn-xs" data-submit-loading="true" data-loading-label="<?= _e('cmdb.show.btn_sync_ci_osv_loading') ?>"><?= svg_icon('refresh') ?> <?= _e('cmdb.show.btn_sync_ci_osv') ?></button>
                </form>
            <?php endif; ?>
            <?php if ($canManageSbom): ?>
                <button type="button" class="btn btn-outline btn-xs" data-modal-open="modal-upload-sbom" data-sbom-open-tab="linux"><?= svg_icon('terminal') ?> <?= _e('cmdb.show.btn_generate_linux_sbom') ?></button>
                <button type="button" class="btn btn-outline btn-xs" data-modal-open="modal-upload-sbom" data-sbom-open-tab="upload"><?= svg_icon('upload') ?> <?= _e('cmdb.show.btn_upload_sbom') ?></button>
                <button type="button" class="btn btn-outline btn-xs" data-modal-open="modal-add-component"><?= svg_icon('plus') ?> <?= _e('cmdb.show.btn_add_component') ?></button>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <?php if ($canManageSbom && !empty($securityCriticalities) && !empty($networkExposures)): ?>
            <form method="post" action="/cmdb/<?= (int) $ci->id ?>/security-classification" class="filter-bar mb-lg">
                <?= \App\Core\Csrf::tokenField() ?>
                <div class="form-group mb-none">
                    <label for="ci_security_criticality"><?= _e('cmdb.show.meta_security_criticality') ?></label>
                    <select id="ci_security_criticality" name="security_criticality" class="form-control">
                        <?php foreach ($securityCriticalities as $crit): ?>
                            <option value="<?= e($crit->value) ?>" <?= $ci->securityCriticality === $crit ? 'selected' : '' ?>><?= e($crit->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="ci_network_exposure"><?= _e('cmdb.show.meta_network_exposure') ?></label>
                    <select id="ci_network_exposure" name="network_exposure" class="form-control">
                        <?php foreach ($networkExposures as $exp): ?>
                            <option value="<?= e($exp->value) ?>" <?= $ci->networkExposure === $exp ? 'selected' : '' ?>><?= e($exp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= _e('cmdb.show.btn_save_security_classification') ?></button>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($canViewVulnerabilities): ?>
            <h4><?= _e('cmdb.show.open_vulns_heading', ['count' => count($openVulnerabilities)]) ?></h4>
            <div class="table-responsive mb-lg">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.show.vuln_col_number') ?></th>
                            <th><?= _e('cmdb.show.vuln_col_title') ?></th>
                            <th><?= _e('cmdb.show.vuln_col_risk') ?></th>
                            <th><?= _e('cmdb.show.vuln_col_status') ?></th>
                            <th><?= _e('cmdb.show.vuln_col_sla') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($openVulnerabilities)): ?>
                            <tr><td colspan="5" class="empty-cell"><?= _e('cmdb.show.open_vulns_empty') ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($openVulnerabilities as $vf): ?>
                                <tr>
                                    <td><a href="/vulnerabilities/findings/<?= (int) $vf->id ?>" class="text-mono text-bold"><?= e($vf->findingNumber) ?></a></td>
                                    <td>
                                        <a href="/vulnerabilities/findings/<?= (int) $vf->id ?>"><?= e($vf->title) ?></a>
                                        <?php if ($vf->isKev): ?>
                                            <span class="badge badge-danger">KEV</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= e($vf->effectiveRisk->badgeClass()) ?>"><?= e($vf->effectiveRisk->label()) ?></span></td>
                                    <td><span class="badge <?= e($vf->status->badgeClass()) ?>"><?= e($vf->status->label()) ?></span></td>
                                    <td><span class="badge <?= e($vf->slaStatus->badgeClass()) ?>"><?= e($vf->slaStatus->label()) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php
            $sbomDocuments = $sbomDocuments ?? [];
            $sbomEcosystems = $sbomEcosystems ?? [];
            $sbomTotalCount = isset($sbomTotalCount) ? (int) $sbomTotalCount : count($softwareComponents);
            $sbomSearch = (string) ($sbomSearch ?? '');
            $sbomEco = (string) ($sbomEco ?? '');
            $sbomDoc = (string) ($sbomDoc ?? '');
            $hasSbomFilter = ($sbomSearch !== '' || $sbomEco !== '' || $sbomDoc !== '');
        ?>

        <?php if (!empty($sbomDocuments)): ?>
            <h4><?= svg_icon('file-text') ?> <?= _e('cmdb.show.sbom_documents_heading', ['count' => count($sbomDocuments)]) ?></h4>
            <div class="table-responsive mb-lg">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.show.sbom_doc_col_name') ?></th>
                            <th><?= _e('cmdb.show.sbom_doc_col_format') ?></th>
                            <th><?= _e('cmdb.show.sbom_doc_col_count') ?></th>
                            <th><?= _e('cmdb.show.sbom_doc_col_updated') ?></th>
                            <th><?= _e('cmdb.show.sbom_doc_col_hash') ?></th>
                            <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sbomDocuments as $sDoc): ?>
                            <tr>
                                <td class="text-bold text-mono"><?= e($sDoc->documentName) ?></td>
                                <td><span class="badge badge-neutral"><?= e($sDoc->sourceType->label()) ?></span></td>
                                <td><span class="badge badge-info"><?= e(format_number($sDoc->componentCount, 0)) ?></span></td>
                                <td><?= e(format_datetime($sDoc->lastSeenAt)) ?></td>
                                <td class="text-mono text-sm sbom-doc-hash" title="<?= e($sDoc->documentHash ?? '') ?>">
                                    <?= $sDoc->documentHash !== null ? e(substr($sDoc->documentHash, 0, 12)) . '...' : '–' ?>
                                </td>
                                <td class="text-right">
                                    <div class="action-group action-group-end">
                                        <a href="<?= safe_href('/cmdb/' . (int) $ci->id . '?sbom_doc=' . rawurlencode($sDoc->documentName) . '#ci-security-sbom') ?>" class="btn btn-outline btn-xs"><?= svg_icon('search') ?> <?= _e('cmdb.show.sbom_doc_btn_filter') ?></a>
                                        <?php if ($canManageSbom): ?>
                                            <form method="post" action="<?= safe_href('/cmdb/' . (int) $ci->id . '/sbom/documents/delete') ?>" class="inline-form">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <input type="hidden" name="source_type" value="<?= e($sDoc->sourceType->value) ?>">
                                                <input type="hidden" name="document_name" value="<?= e($sDoc->documentName) ?>">
                                                <button type="submit"
                                                        class="btn btn-outline btn-xs"
                                                        data-confirm="<?= _e('cmdb.show.sbom_doc_delete_confirm', ['name' => $sDoc->documentName, 'count' => $sDoc->componentCount]) ?>">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h4><?= _e('cmdb.show.sbom_components_heading', ['count' => format_number($sbomTotalCount, 0)]) ?></h4>

        <?php if ($sbomTotalCount > 0 || $hasSbomFilter): ?>
            <form method="get" action="<?= safe_href('/cmdb/' . (int) $ci->id) ?>#ci-security-sbom" class="filter-bar mb-md" data-fs-filter-target="ci-security-sbom">
                <div class="form-group filter-field mb-none">
                    <label for="sbom_filter_q"><?= _e('cmdb.show.sbom_filter_search') ?></label>
                    <input type="search" id="sbom_filter_q" name="sbom_q" class="form-control form-control-sm"
                           value="<?= e($sbomSearch) ?>"
                           placeholder="<?= _e('cmdb.show.sbom_filter_search_ph') ?>">
                </div>
                <?php if (!empty($sbomEcosystems)): ?>
                    <div class="form-group filter-field mb-none">
                        <label for="sbom_filter_eco"><?= _e('cmdb.show.sbom_ecosystem_label') ?></label>
                        <select id="sbom_filter_eco" name="sbom_eco" class="form-control form-control-sm">
                            <option value=""><?= _e('cmdb.show.sbom_filter_all_ecosystems') ?></option>
                            <?php foreach ($sbomEcosystems as $ecoOpt): ?>
                                <option value="<?= e($ecoOpt) ?>" <?= strtolower($sbomEco) === strtolower($ecoOpt) ? 'selected' : '' ?>><?= e($ecoOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <?php if (!empty($sbomDocuments)): ?>
                    <div class="form-group filter-field mb-none">
                        <label for="sbom_filter_doc"><?= _e('cmdb.show.sbom_filter_document') ?></label>
                        <select id="sbom_filter_doc" name="sbom_doc" class="form-control form-control-sm">
                            <option value=""><?= _e('cmdb.show.sbom_filter_all_documents') ?></option>
                            <option value="__manual__" <?= $sbomDoc === '__manual__' ? 'selected' : '' ?>><?= _e('cmdb.show.sbom_filter_manual_only') ?></option>
                            <?php foreach ($sbomDocuments as $sDoc): ?>
                                <option value="<?= e($sDoc->documentName) ?>" <?= $sbomDoc === $sDoc->documentName ? 'selected' : '' ?>><?= e($sDoc->documentName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="filter-actions action-group">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.show.sbom_filter_apply') ?></button>
                    <?php if ($hasSbomFilter): ?>
                        <a href="<?= safe_href('/cmdb/' . (int) $ci->id) ?>#ci-security-sbom" class="btn btn-outline btn-sm"><?= _e('cmdb.show.sbom_filter_reset') ?></a>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>

        <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="ci-security-sbom" data-fs-title="<?= _e('cmdb.show.sbom_components_heading', ['count' => format_number($sbomTotalCount, 0)]) ?>">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.show.sbom_col_product') ?></th>
                        <th><?= _e('cmdb.show.sbom_col_vendor') ?></th>
                        <th><?= _e('cmdb.show.sbom_col_version') ?></th>
                        <th><?= _e('cmdb.show.sbom_col_identifier') ?></th>
                        <th><?= _e('cmdb.show.sbom_col_source') ?></th>
                        <?php if ($canManageSbom): ?>
                            <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($softwareComponents)): ?>
                        <tr>
                            <td colspan="<?= $canManageSbom ? '6' : '5' ?>" class="empty-cell">
                                <?= $hasSbomFilter ? _e('cmdb.show.sbom_empty_filtered') : _e('cmdb.show.sbom_empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($softwareComponents as $comp): ?>
                            <tr>
                                <td class="text-bold">
                                    <?= e($comp->product) ?>
                                    <?php if ($comp->ecosystem !== null && $comp->ecosystem !== ''): ?>
                                        <span class="badge badge-neutral"><?= e($comp->ecosystem) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($comp->vendor ?? '–') ?></td>
                                <td class="text-mono"><?= e($comp->version ?? '–') ?></td>
                                <td class="text-mono text-sm"><?= e($comp->purl ?? $comp->cpe23 ?? '–') ?></td>
                                <td>
                                    <span class="badge badge-neutral"><?= e($comp->sourceType->label()) ?></span>
                                    <?php if ($comp->sbomDocumentName !== null && $comp->sbomDocumentName !== ''): ?>
                                        <div class="text-muted text-sm text-mono"><?= e($comp->sbomDocumentName) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManageSbom): ?>
                                    <td class="text-right">
                                        <form method="post" action="<?= safe_href('/cmdb/' . (int) $ci->id . '/components/' . (int) $comp->id . '/delete') ?>" class="inline-form">
                                            <?= \App\Core\Csrf::tokenField() ?>
                                            <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('cmdb.show.sbom_delete_confirm') ?>"><?= svg_icon('trash') ?></button>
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
            if (isset($sbomPagination) && $sbomPagination instanceof \App\DTOs\PaginationDto) {
                $pagination = $sbomPagination;
                $paginationItemCount = count($softwareComponents);
                include dirname(__DIR__) . '/partials/pagination.php';
            }
        ?>
        </div>
    </div>
</div>

<?php if (!empty($isIrmModuleActive) && isset($irmCertScheduleRow) && $irmCertScheduleRow instanceof \App\DTOs\CertificationScheduleOverviewRowDto): ?>
<?php
    $ciSched = $irmCertScheduleRow->schedule;
    $ciSchedInterval = $ciSched?->intervalType ?? \App\Enums\IrmCertificationInterval::NONE;
    $ciSchedType = $ciSched?->campaignType ?? \App\Enums\IrmCampaignType::SOLL_SOLL;
    $ciSchedSettings = $irmCertScheduleSettings ?? new \App\DTOs\CertificationScheduleSettingsDto();
    $ciSchedIntervals = $irmCertScheduleIntervals ?? \App\Enums\IrmCertificationInterval::cases();
    $ciSchedCampTypes = $irmCertCampaignTypes ?? \App\Enums\IrmCampaignType::cases();
    $ciSchedSuggestedJson = json_encode(
        $irmCertScheduleRow->suggestedDatesByInterval,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    );
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('calendar') ?> <?= _e('cmdb.show.irm_cert_schedule_heading') ?></h3>
        <div class="action-group">
            <span class="badge <?= e($irmCertScheduleRow->complianceStatus->badgeClass()) ?>">
                <?= e($irmCertScheduleRow->complianceStatus->label()) ?>
            </span>
            <?php if ($irmCertScheduleRow->activeCampaign !== null): ?>
                <a href="<?= safe_href('/irm/certification/' . (int) $irmCertScheduleRow->activeCampaign->id) ?>" class="btn btn-sm btn-outline">
                    <?= _e('irm.schedules.btn_open_active') ?>
                </a>
            <?php elseif ($irmCertScheduleRow->canQuickStart && $ci->accessControlStatus->allowsRecertification()): ?>
                <form method="POST" action="<?= safe_href('/irm/certification/schedules/' . (int) $ci->id . '/start') ?>" class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <input type="hidden" name="return_to" value="cmdb">
                    <button type="submit"
                            class="btn btn-sm btn-outline"
                            data-confirm="<?= _e('irm.schedules.quick_start_confirm', ['ci' => $ci->name]) ?>"
                            data-confirm-title="<?= _e('irm.schedules.quick_start_confirm_title') ?>">
                        <?= svg_icon('play') ?> <?= _e('irm.schedules.btn_quick_start') ?>
                    </button>
                </form>
            <?php endif; ?>
            <?php if ($irmCertScheduleRow->canEdit && $ci->accessControlStatus->allowsRecertification()): ?>
                <button type="button" class="btn btn-sm btn-outline" data-modal-open="modal-cmdb-irm-schedule">
                    <?= svg_icon('edit') ?> <?= _e('cmdb.show.irm_cert_schedule_edit_btn') ?>
                </button>
            <?php endif; ?>
            <?php if (!empty($canEditAccessControl)): ?>
                <button type="button" class="btn btn-sm btn-outline" data-modal-open="modal-cmdb-access-control">
                    <?= svg_icon('shield') ?> <?= _e('cmdb.show.btn_edit_access_control') ?>
                </button>
            <?php endif; ?>
            <?php if (!empty($canViewIrmCertPlanning)): ?>
                <a href="/irm/certification?tab=schedules" class="btn btn-sm btn-outline">
                    <?= svg_icon('external-link') ?> <?= _e('cmdb.show.irm_cert_schedule_planning_link') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body">
        <dl class="meta-list">
            <dt><?= _e('cmdb.show.meta_access_control') ?></dt>
            <dd><span class="badge <?= e($ci->accessControlStatus->badgeClass()) ?>"><?= e($ci->accessControlStatus->label()) ?></span></dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_interval') ?></dt>
            <dd><span class="badge <?= e($ciSchedInterval->badgeClass()) ?>"><?= e($ciSchedInterval->label()) ?></span></dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_type') ?></dt>
            <dd>
                <?php if ($ciSchedInterval->isScheduled()): ?>
                    <span class="badge <?= e($ciSchedType->badgeClass()) ?>"><?= e($ciSchedType->shortLabel()) ?></span>
                <?php else: ?>
                    <span class="text-muted">–</span>
                <?php endif; ?>
            </dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_next_due') ?></dt>
            <dd>
                <?php if ($ciSchedInterval->isScheduled() && $ciSched?->nextDueDate !== null): ?>
                    <strong><?= e($ciSched->nextDueDate) ?></strong>
                <?php else: ?>
                    <span class="text-muted">–</span>
                <?php endif; ?>
            </dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_reviewer') ?></dt>
            <dd>
                <?php if ($irmCertScheduleRow->effectiveReviewerName !== null): ?>
                    <?= e($irmCertScheduleRow->effectiveReviewerName) ?>
                <?php else: ?>
                    <span class="text-danger"><?= _e('irm.schedules.reviewer_missing') ?></span>
                <?php endif; ?>
            </dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_deadline') ?></dt>
            <dd><?= _e('irm.schedules.deadline_days_meta', ['days' => (int) $irmCertScheduleRow->effectiveDeadlineDays]) ?></dd>

            <dt><?= _e('cmdb.show.irm_cert_schedule_meta_last_completed') ?></dt>
            <dd>
                <?php if ($irmCertScheduleRow->latestCompletedCampaign !== null): ?>
                    <a href="<?= safe_href('/irm/certification/' . (int) $irmCertScheduleRow->latestCompletedCampaign->id) ?>">
                        <?= e(format_date($irmCertScheduleRow->latestCompletedCampaign->completedAt ?? $irmCertScheduleRow->latestCompletedCampaign->createdAt)) ?>
                    </a>
                <?php else: ?>
                    <span class="text-muted"><?= _e('irm.schedules.no_completed_yet') ?></span>
                <?php endif; ?>
            </dd>
        </dl>

        <?php if ($ci->accessControlStatus === \App\Enums\CiAccessControlStatus::NO): ?>
            <p class="text-muted mb-none mt-sm"><?= _e('irm.schedules.access_control_no_hint') ?></p>
        <?php elseif ($ci->accessControlStatus === \App\Enums\CiAccessControlStatus::UNKNOWN): ?>
            <p class="text-muted mb-none mt-sm"><?= _e('irm.schedules.access_control_unknown_hint') ?></p>
        <?php endif; ?>

        <?php if ($irmCertScheduleRow->blockerMessage !== null && $irmCertScheduleRow->blockerMessage !== ''): ?>
            <p class="text-danger mb-none mt-sm"><?= svg_icon('warning') ?> <?= e($irmCertScheduleRow->blockerMessage) ?></p>
        <?php endif; ?>

        <?php if (!$irmCertScheduleRow->canEdit): ?>
            <p class="text-muted mb-none mt-sm"><?= _e('cmdb.show.irm_cert_schedule_readonly_hint') ?></p>
        <?php endif; ?>
    </div>
</div>

<?php if ($irmCertScheduleRow->canEdit): ?>
<div id="modal-cmdb-irm-schedule" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('irm.schedules.modal_edit_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-cmdb-irm-schedule" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="POST"
              action="<?= safe_href('/irm/certification/schedules/' . (int) $ci->id) ?>"
              class="form-stack"
              data-irm-schedule-form="true"
              data-original-interval="<?= e($ciSchedInterval->value) ?>"
              data-original-due="<?= e($ciSched?->nextDueDate ?? '') ?>"
              data-suggested-by-interval="<?= e((string) $ciSchedSuggestedJson) ?>">
            <?= \App\Core\Csrf::tokenField() ?>
            <input type="hidden" name="return_to" value="cmdb">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="cmdb_sched_interval"><?= _e('irm.schedules.field_interval') ?></label>
                    <select id="cmdb_sched_interval" name="interval_type" class="form-control" data-schedule-interval="true" required>
                        <?php foreach ($ciSchedIntervals as $iv): ?>
                            <option value="<?= e($iv->value) ?>" <?= $ciSchedInterval === $iv ? 'selected' : '' ?>><?= e($iv->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none" data-schedule-active-field="true">
                    <label for="cmdb_sched_type"><?= _e('irm.schedules.field_campaign_type') ?></label>
                    <select id="cmdb_sched_type" name="campaign_type" class="form-control" data-schedule-type="true">
                        <?php foreach ($ciSchedCampTypes as $ct): ?>
                            <option value="<?= e($ct->value) ?>" <?= $ciSchedType === $ct ? 'selected' : '' ?>><?= e($ct->shortLabel()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col" data-schedule-active-field="true">
                <div class="form-group mb-none">
                    <label for="cmdb_sched_next_due"><?= _e('irm.schedules.field_next_due_date') ?></label>
                    <input type="date" id="cmdb_sched_next_due" name="next_due_date" class="form-control"
                           data-schedule-due="true"
                           value="<?= e($ciSched?->nextDueDate ?? '') ?>">
                    <small class="text-muted"><?= _e('irm.schedules.field_next_due_hint') ?></small>
                </div>
                <div class="form-group mb-none">
                    <label for="cmdb_sched_deadline_days"><?= _e('irm.schedules.field_deadline_override') ?></label>
                    <input type="number" id="cmdb_sched_deadline_days" name="deadline_days_override" class="form-control" min="1" max="365"
                           value="<?= $ciSched?->deadlineDaysOverride !== null ? (int) $ciSched->deadlineDaysOverride : '' ?>"
                           placeholder="<?= _e('irm.schedules.field_deadline_override_ph', ['days' => (int) $ciSchedSettings->defaultDeadlineDays]) ?>">
                </div>
            </div>

            <div class="form-group mb-none" data-schedule-active-field="true">
                <label for="cmdb_sched_reviewer"><?= _e('irm.schedules.field_default_reviewer') ?></label>
                <select id="cmdb_sched_reviewer" name="default_reviewer_id" class="form-control">
                    <option value=""><?= _e('irm.schedules.field_default_reviewer_auto') ?></option>
                    <?php foreach (($irmActiveUsers ?? []) as $u): ?>
                        <option value="<?= (int) $u->id ?>" <?= $ciSched?->defaultReviewerId === $u->id ? 'selected' : '' ?>>
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none <?= $ciSchedType->requiresSnapshot() && $ciSchedInterval->isScheduled() ? '' : 'is-hidden' ?>" data-schedule-soll-ist-only="true">
                <label class="checkbox-label">
                    <input type="checkbox" id="cmdb_sched_auto_snapshot" name="auto_start_on_fresh_snapshot" value="1" <?= ($ciSched === null || $ciSched->autoStartOnFreshSnapshot) ? 'checked' : '' ?>>
                    <span><?= _e('irm.schedules.field_auto_start_snapshot') ?></span>
                </label>
            </div>

            <div class="form-group mb-none">
                <label for="cmdb_sched_reason" data-schedule-reason-label="true"><?= _e('irm.schedules.field_change_reason') ?></label>
                <textarea id="cmdb_sched_reason" name="change_reason" class="form-control" rows="2"
                          data-schedule-reason-input="true"
                          placeholder="<?= _e('irm.schedules.field_change_reason_ph') ?>"></textarea>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-cmdb-irm-schedule"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('irm.schedules.btn_save_schedule') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if (!empty($canEditAccessControl)): ?>
<div id="modal-cmdb-access-control" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('irm.schedules.modal_access_control_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-cmdb-access-control" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="POST"
              action="<?= safe_href('/cmdb/' . (int) $ci->id . '/access-control') ?>"
              class="form-stack"
              data-access-control-form="true"
              data-original-ac-status="<?= e($ci->accessControlStatus->value) ?>">
            <?= \App\Core\Csrf::tokenField() ?>
            <input type="hidden" name="return_to" value="cmdb">

            <div class="form-group mb-none">
                <label for="cmdb_ac_status_select"><?= _e('cmdb.form.access_control_status') ?></label>
                <select id="cmdb_ac_status_select" name="access_control_status" class="form-control" data-ac-status-select="true" required>
                    <?php foreach (($accessControlStatuses ?? \App\Enums\CiAccessControlStatus::cases()) as $acs): ?>
                        <option value="<?= e($acs->value) ?>" <?= $ci->accessControlStatus === $acs ? 'selected' : '' ?>>
                            <?= e($acs->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none is-hidden" data-ac-reason-group="true">
                <label for="cmdb_ac_reason_input" data-ac-reason-label="true"><?= _e('cmdb.form.access_control_change_reason') ?></label>
                <textarea id="cmdb_ac_reason_input" name="reason" class="form-control" rows="2"
                          data-ac-reason-input="true"
                          placeholder="<?= _e('cmdb.form.access_control_change_reason_ph') ?>"></textarea>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-cmdb-access-control"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($isIrmModuleActive) && !empty($canViewIrmConnectors)): ?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('plug') ?> <?= _e('cmdb.show.irm_connectors_heading', ['count' => count($irmConnectors ?? [])]) ?></h3>
        <?php if (!empty($canManageIrmConnectors)): ?>
            <a href="<?= safe_href('/irm/entitlements/connectors?ci_id=' . (int) $ci->id) ?>" class="btn btn-sm btn-outline">
                <?= svg_icon('external-link') ?> <?= _e('cmdb.show.irm_connectors_manage') ?>
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body p-none">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.show.irm_connectors_col_name') ?></th>
                        <th><?= _e('cmdb.show.irm_connectors_col_url') ?></th>
                        <th><?= _e('cmdb.show.irm_connectors_col_auth') ?></th>
                        <th><?= _e('cmdb.show.irm_connectors_col_status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($irmConnectors)): ?>
                        <tr>
                            <td colspan="4" class="empty-cell"><?= _e('cmdb.show.irm_connectors_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($irmConnectors as $irmConn): ?>
                            <?php $isInternalConn = $irmConn->isInternalServiceAnker(); ?>
                            <tr>
                                <td>
                                    <strong><?= e($irmConn->name) ?></strong>
                                    <?php if ($isInternalConn): ?>
                                        <span class="badge badge-info"><?= _e('irm.connectors.badge_system_builtin') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono">
                                    <?= $isInternalConn ? e($irmConn->targetUrl) : (e($irmConn->httpMethod) . ' ' . e($irmConn->targetUrl)) ?>
                                </td>
                                <td>
                                    <?php if ($isInternalConn): ?>
                                        <span class="badge badge-neutral"><?= _e('irm.connectors.badge_internal_auth') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-info"><?= e($irmConn->authType->label()) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $irmConn->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $irmConn->isActive ? _e('irm.common.status_active') : _e('irm.common.status_inactive') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageSbom): ?>
<?php $sbomBaseUrlVal = (string) ($sbomBaseUrl ?? 'https://serviceanker.example.local'); ?>
<div id="modal-upload-sbom" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg"
         data-sbom-assistant="true"
         data-ci-id="<?= (int) $ci->id ?>"
         data-ci-number="<?= e($ci->ciNumber) ?>"
         data-ci-name="<?= e($ci->name) ?>"
         data-base-url="<?= e($sbomBaseUrlVal) ?>">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.show.modal_sbom_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-upload-sbom" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <div class="action-group mb-lg" role="tablist">
            <button type="button" class="btn btn-secondary btn-sm" role="tab" aria-selected="true" data-sbom-tab-btn="upload">
                <?= svg_icon('upload') ?> <?= _e('cmdb.show.sbom_tab_upload') ?>
            </button>
            <button type="button" class="btn btn-outline btn-sm" role="tab" aria-selected="false" data-sbom-tab-btn="linux">
                <?= svg_icon('terminal') ?> <?= _e('cmdb.show.sbom_tab_linux_generator') ?>
            </button>
        </div>

        <div data-sbom-tab-panel="upload">
            <form method="post" action="<?= safe_href('/cmdb/' . (int) $ci->id . '/sbom/upload') ?>" enctype="multipart/form-data" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <div class="form-group mb-none">
                    <label for="sbom_file"><?= _e('cmdb.show.sbom_file_label') ?></label>
                    <input type="file" id="sbom_file" name="sbom_file" class="form-control" accept=".json,application/json" required>
                </div>
                <div class="form-group mb-none">
                    <input type="hidden" name="sync_os_metadata" value="0">
                    <label class="checkbox-label">
                        <input type="checkbox" name="sync_os_metadata" value="1" checked>
                        <span><?= _e('cmdb.show.sbom_sync_os_label') ?></span>
                    </label>
                </div>
                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-upload-sbom"><?= _e('cmdb.common.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('cmdb.show.btn_upload_sbom') ?></button>
                </div>
            </form>
        </div>

        <div data-sbom-tab-panel="linux" class="form-stack is-hidden">
            <div class="flex-between">
                <a href="<?= safe_href('/cmdb/sbom/linux-script') ?>" class="btn btn-secondary btn-sm">
                    <?= svg_icon('download') ?> <?= _e('cmdb.show.sbom_linux_download_btn') ?>
                </a>
                <a href="<?= safe_href('/admin/cmdb/api-keys') ?>" class="btn btn-outline btn-xs">
                    <?= _e('cmdb.show.sbom_linux_api_keys_link') ?>
                </a>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="sbom_linux_mode"><?= _e('cmdb.show.sbom_linux_mode_label') ?></label>
                    <select id="sbom_linux_mode" class="form-control form-control-sm" data-sbom-mode="true">
                        <option value="local"><?= _e('cmdb.show.sbom_linux_mode_local') ?></option>
                        <option value="push_ci"><?= _e('cmdb.show.sbom_linux_mode_push_ci') ?></option>
                        <option value="push_fleet"><?= _e('cmdb.show.sbom_linux_mode_push_fleet') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="sbom_linux_doc"><?= _e('cmdb.show.sbom_linux_doc_label') ?></label>
                    <input type="text" id="sbom_linux_doc" class="form-control form-control-sm text-mono"
                           value="linux-os-sbom.cdx.json" data-sbom-doc-input="true">
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="sbom_linux_scan_path"><?= _e('cmdb.show.sbom_linux_scan_path_label') ?></label>
                <input type="text" id="sbom_linux_scan_path" class="form-control form-control-sm text-mono"
                       placeholder="/var/www,/opt/app" data-sbom-scan-path="true">
            </div>

            <div class="action-group">
                <label class="checkbox-label">
                    <input type="checkbox" value="1" data-sbom-flag="pip">
                    <span><?= _e('cmdb.show.sbom_linux_flag_pip') ?></span>
                </label>
                <label class="checkbox-label">
                    <input type="checkbox" value="1" data-sbom-flag="containers">
                    <span><?= _e('cmdb.show.sbom_linux_flag_containers') ?></span>
                </label>
                <label class="checkbox-label">
                    <input type="checkbox" value="1" checked data-sbom-flag="sync_os">
                    <span><?= _e('cmdb.show.sbom_linux_flag_sync_os') ?></span>
                </label>
                <label class="checkbox-label is-hidden" data-sbom-push-only="true">
                    <input type="checkbox" value="1" checked data-sbom-flag="gzip">
                    <span><?= _e('cmdb.show.sbom_linux_flag_gzip') ?></span>
                </label>
            </div>

            <div class="form-group mb-none">
                <div class="flex-between mb-sm">
                    <label class="mb-none"><?= _e('cmdb.show.sbom_linux_cmd_label') ?></label>
                    <button type="button" class="btn btn-outline btn-xs" data-sbom-copy="script">
                        <?= svg_icon('copy') ?> <?= _e('cmdb.show.sbom_linux_copy_btn') ?>
                    </button>
                </div>
                <pre class="sbom-command-pre" data-sbom-cmd-output="true"></pre>
            </div>

            <details class="cmdb-extra-details">
                <summary><?= _e('cmdb.show.sbom_linux_alt_summary') ?></summary>
                <div class="form-group mt-sm mb-none">
                    <div class="flex-between mb-sm">
                        <span class="text-muted text-sm"><?= _e('cmdb.show.sbom_linux_alt_hint') ?></span>
                        <button type="button" class="btn btn-outline btn-xs" data-sbom-copy="alt">
                            <?= svg_icon('copy') ?> <?= _e('cmdb.show.sbom_linux_copy_btn') ?>
                        </button>
                    </div>
                    <pre class="sbom-command-pre" data-sbom-alt-output="true"></pre>
                </div>
            </details>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-upload-sbom"><?= _e('cmdb.common.btn_close') ?></button>
            </div>
        </div>
    </div>
</div>

<div id="modal-add-component" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.show.modal_component_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-add-component" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/<?= (int) $ci->id ?>/components" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="comp_product"><?= _e('cmdb.show.sbom_col_product') ?></label>
                    <input type="text" id="comp_product" name="product" class="form-control" required placeholder="openssl">
                </div>
                <div class="form-group mb-none">
                    <label for="comp_vendor"><?= _e('cmdb.show.sbom_col_vendor') ?></label>
                    <input type="text" id="comp_vendor" name="vendor" class="form-control" placeholder="openssl">
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="comp_version"><?= _e('cmdb.show.sbom_col_version') ?></label>
                    <input type="text" id="comp_version" name="version" class="form-control" placeholder="3.0.12">
                </div>
                <div class="form-group mb-none">
                    <label for="comp_ecosystem"><?= _e('cmdb.show.sbom_ecosystem_label') ?></label>
                    <input type="text" id="comp_ecosystem" name="ecosystem" class="form-control" placeholder="deb / npm / maven">
                </div>
            </div>
            <div class="form-group mb-none">
                <label for="comp_cpe23">CPE 2.3</label>
                <input type="text" id="comp_cpe23" name="cpe23" class="form-control text-mono" placeholder="cpe:2.3:a:openssl:openssl:3.0.12:*:*:*:*:*:*:*">
            </div>
            <div class="form-group mb-none">
                <label for="comp_purl">Package URL (PURL)</label>
                <input type="text" id="comp_purl" name="purl" class="form-control text-mono" placeholder="pkg:deb/debian/openssl@3.0.12">
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-add-component"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div id="modal-add-relation" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.show.modal_relation_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-add-relation" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/<?= (int) $ci->id ?>/relationships" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label><?= _e('cmdb.show.modal_relation_parent') ?></label>
                <input type="text" class="form-control" value="<?= e($ci->ciNumber) ?> – <?= e($ci->name) ?>" disabled>
            </div>

            <div class="form-group mb-none">
                <label for="relation_type"><?= _e('cmdb.show.modal_relation_type') ?></label>
                <select id="relation_type" name="relation_type" class="form-control" required>
                    <?php foreach ($relationTypes as $rt): ?>
                        <option value="<?= e($rt->value) ?>"><?= e($rt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="child_ci_id"><?= _e('cmdb.show.modal_relation_child') ?></label>
                <select id="child_ci_id" name="child_ci_id" class="form-control" required>
                    <option value=""><?= _e('cmdb.common.none_selected') ?></option>
                    <?php foreach ($allCis as $other): ?>
                        <?php if ($other->id !== $ci->id): ?>
                            <option value="<?= (int) $other->id ?>">
                                <?= e($other->ciNumber) ?> – <?= e($other->name) ?> (<?= e($other->type->label()) ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-add-relation"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-dispose-asset" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none text-danger"><?= _e('cmdb.show.modal_dispose_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-dispose-asset" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <p class="text-muted">
            <?= _e('cmdb.show.modal_dispose_desc_prefix') ?> <strong><?= _e('cmdb.show.modal_dispose_desc_status') ?></strong> <?= _e('cmdb.show.modal_dispose_desc_suffix') ?>
        </p>
        <form method="post" action="/cmdb/<?= (int) $ci->id ?>/dispose" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="disposal_company"><?= _e('cmdb.show.dispose_company_label') ?></label>
                <input type="text" id="disposal_company" name="disposal_company" class="form-control" required placeholder="<?= _e('cmdb.show.dispose_company_ph') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="certificate_number"><?= _e('cmdb.show.dispose_cert_label') ?></label>
                    <input type="text" id="certificate_number" name="certificate_number" class="form-control text-mono" required placeholder="<?= _e('cmdb.show.dispose_cert_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="security_level"><?= _e('cmdb.show.dispose_level_label') ?></label>
                    <select id="security_level" name="security_level" class="form-control" required>
                        <option value="H-5"><?= _e('cmdb.show.dispose_level_h5') ?></option>
                        <option value="H-4"><?= _e('cmdb.show.dispose_level_h4') ?></option>
                        <option value="E-4"><?= _e('cmdb.show.dispose_level_e4') ?></option>
                        <option value="D-3"><?= _e('cmdb.show.dispose_level_d3') ?></option>
                        <option value="P-5"><?= _e('cmdb.show.dispose_level_p5') ?></option>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="disposal_date"><?= _e('cmdb.show.dispose_date_label') ?></label>
                <input type="date" id="disposal_date" name="disposal_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-dispose-asset"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-danger" data-confirm="<?= _e('cmdb.show.dispose_confirm_msg') ?>" data-confirm-title="<?= _e('cmdb.show.dispose_confirm_title') ?>" data-confirm-btn="<?= _e('cmdb.show.dispose_confirm_btn') ?>"><?= _e('cmdb.show.dispose_submit_btn') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-edit-ci" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.show.modal_edit_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-edit-ci" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post"
              action="/cmdb/<?= (int) $ci->id ?>"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-access-control-form="true"
              data-original-ac-status="<?= e($ci->accessControlStatus->value) ?>"
              data-id-prefix="modal_attr_"
              data-compact="true"
              data-type-templates="<?= e((string) $templatesJson) ?>"
              data-initial-attributes="<?= e((string) $attributesJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_ci_number"><?= _e('cmdb.form.ci_number') ?></label>
                    <input type="text" id="edit_ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="edit_name"><?= _e('cmdb.form.name') ?></label>
                    <input type="text" id="edit_name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_asset_tag"><?= _e('cmdb.form.asset_tag') ?></label>
                    <input type="text" id="edit_asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="edit_barcode_data"><?= _e('cmdb.form.barcode') ?></label>
                    <input type="text" id="edit_barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_type"><?= _e('cmdb.form.type') ?></label>
                    <select id="edit_type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach (($ciTypes ?? \App\Enums\CiType::cases()) as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type->value === $t->value ? 'selected' : '' ?>><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="edit_status"><?= _e('cmdb.form.status') ?></label>
                    <select id="edit_status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_access_control_status"><?= _e('cmdb.form.access_control_status') ?></label>
                    <select id="edit_access_control_status" name="access_control_status" class="form-control" data-ac-status-select="true">
                        <?php foreach (($accessControlStatuses ?? \App\Enums\CiAccessControlStatus::cases()) as $acs): ?>
                            <option value="<?= e($acs->value) ?>" <?= $ci->accessControlStatus === $acs ? 'selected' : '' ?>>
                                <?= e($acs->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none is-hidden" data-ac-reason-group="true">
                    <label for="edit_access_control_change_reason" data-ac-reason-label="true"><?= _e('cmdb.form.access_control_change_reason') ?></label>
                    <input type="text" id="edit_access_control_change_reason" name="access_control_change_reason" class="form-control"
                           data-ac-reason-input="true"
                           placeholder="<?= _e('cmdb.form.access_control_change_reason_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_ip_address"><?= _e('cmdb.form.ip_address') ?></label>
                    <input type="text" id="edit_ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="edit_location"><?= _e('cmdb.form.location') ?></label>
                    <input type="text" id="edit_location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>">
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="edit_business_owner_position_id"><?= _e('cmdb.form.business_owner_org') ?></label>
                <select id="edit_business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('cmdb.common.none_position') ?></option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>" <?= $ci->businessOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_technical_owner_position_id"><?= _e('cmdb.form.technical_owner') ?></label>
                    <select id="edit_technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->technicalOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="edit_access_manager_position_id"><?= _e('cmdb.form.access_manager') ?></label>
                    <select id="edit_access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.common.none_position') ?></option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->accessManagerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="modal-type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> <?= _e('cmdb.form.type_attributes_heading') ?>
                </h4>
                <div id="modal-type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="modal-extra-attributes-details" data-cmdb-extra-details="true">
                <summary><?= _e('cmdb.form.extra_attributes_summary') ?></summary>
                <div class="form-group mt-lg mb-none">
                    <textarea id="edit_attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="2" placeholder="<?= _e('cmdb.form.extra_attributes_ph') ?>"></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-edit-ci"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save_changes') ?></button>
            </div>
        </form>
    </div>
</div>
