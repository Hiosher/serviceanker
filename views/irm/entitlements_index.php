<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmEntitlement> $entitlements
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmProvisioningConnector>|null $connectors
 * @var list<\App\Models\IrmProvisioningConnector>|null $webhookConnectors
 * @var \App\Models\IrmProvisioningConnector|null $internalConnector
 * @var array{
 *     roles: list<array{target: string, slug: string, label: string}>,
 *     service_centers: list<array{target: string, slug: string, member_role: string, label: string, is_confidential: bool}>,
 *     groups: list<array{target: string, slug: string, label: string}>
 * }|null $serviceAnkerTargets
 * @var bool|null $isSystemAdmin
 * @var bool|null $canViewConnectors
 * @var int|null $selectedCiId
 * @var list<\App\Enums\IrmRiskLevel> $riskLevels
 * @var list<\App\Enums\IrmProvisioningType> $provTypes
 */
$connectors = $connectors ?? [];
$webhookConnectors = $webhookConnectors ?? array_values(array_filter($connectors, static fn($c) => !$c->isInternalServiceAnker()));
$internalConnector = $internalConnector ?? null;
$serviceAnkerTargets = $serviceAnkerTargets ?? ['roles' => [], 'service_centers' => [], 'groups' => []];
$isSystemAdmin = (bool) ($isSystemAdmin ?? false);
$canViewConnectors = (bool) ($canViewConnectors ?? false);
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.entitlements.manage')
    || \App\Core\Session::hasPermission('irm.admin')
);
$canViewPositions = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.audit.view')
    || \App\Core\Session::hasPermission('system.settings');
$canViewQueue = \App\Core\Session::hasPermission('irm.fulfillment.process')
    || \App\Core\Session::hasPermission('irm.audit.view');
$csrfToken = \App\Core\Session::getCsrfToken();
$entitlementTotalCount = isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($entitlements);
$internalConnectorCiId = ($internalConnector !== null && $internalConnector->ciId !== null) ? (int) $internalConnector->ciId : 0;
?>
<div data-irm-entitlements-root="true" data-internal-connector-ci-id="<?= $internalConnectorCiId > 0 ? $internalConnectorCiId : '' ?>">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-none" aria-label="<?= _e('irm.entitlements.tabs_aria') ?>">
            <a href="/irm/entitlements" class="data-tab-link active">
                <?= svg_icon('shield') ?> <?= _e('irm.entitlements.tab_entitlements', ['count' => $entitlementTotalCount]) ?>
            </a>
            <?php if ($canViewConnectors): ?>
                <a href="/irm/entitlements/connectors<?= $selectedCiId !== null ? '?ci_id=' . (int) $selectedCiId : '' ?>" class="data-tab-link">
                    <?= svg_icon('plug') ?> <?= _e('irm.entitlements.tab_connectors', ['count' => count($connectors)]) ?>
                </a>
            <?php endif; ?>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <span class="badge badge-neutral"><?= _e('irm.entitlements.count_badge', ['count' => $entitlementTotalCount]) ?></span>
        <?php if ($isSystemAdmin && $internalConnectorCiId > 0): ?>
            <form method="POST"
                  action="/irm/entitlements/connectors/sync-serviceanker-catalog"
                  class="inline-form"
                  data-confirm="<?= _e('irm.entitlements.sync_catalog_confirm') ?>"
                  data-confirm-title="<?= _e('irm.entitlements.sync_catalog_confirm_title') ?>"
                  data-confirm-type="info"
                  data-confirm-btn="<?= _e('irm.connectors.btn_sync_catalog') ?>">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="return_to" value="entitlements">
                <button type="submit" class="btn btn-sm btn-outline">
                    <?= svg_icon('refresh-cw') ?> <?= _e('irm.entitlements.btn_sync_serviceanker_catalog') ?>
                </button>
            </form>
        <?php endif; ?>
        <?php if ($canViewPositions): ?>
            <a href="/irm/positions" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_positions') ?></a>
        <?php endif; ?>
        <?php if ($canViewQueue): ?>
            <a href="/irm/queue" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_queue') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="GET" action="/irm/entitlements" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="ci_filter"><?= _e('irm.common.col_ci') ?></label>
            <select id="ci_filter" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('irm.entitlements.filter_all_cis') ?></option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                        <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('irm.common.btn_filter') ?></button>
            <?php if ($selectedCiId !== null): ?>
                <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <?php if ($canManage): ?>
    <div class="irm-card-section-surface">
        <h3 class="irm-section-title"><?= _e('irm.entitlements.create_heading') ?></h3>
        <form method="POST" action="/irm/entitlements" class="irm-inline-create-grid" data-irm-entitlement-create-form="true">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="form-group mb-none">
                <label for="ci_id"><?= _e('irm.common.ci_required') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value=""><?= _e('irm.entitlements.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-none">
                <label for="name"><?= _e('irm.entitlements.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.entitlements.field_name_ph') ?>" required>
            </div>
            <div class="form-group mb-none">
                <label for="identifier"><?= _e('irm.entitlements.field_identifier') ?></label>
                <input type="text" id="identifier" name="identifier" class="form-control" placeholder="<?= _e('irm.entitlements.field_identifier_ph') ?>" required>
            </div>
            <div class="form-group mb-none">
                <label for="risk_level"><?= _e('irm.common.col_risk_level') ?></label>
                <select id="risk_level" name="risk_level" class="form-control">
                    <?php foreach ($riskLevels as $rl): ?>
                        <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-none">
                <label for="provisioning_type"><?= _e('irm.common.col_provisioning_type') ?></label>
                <select id="provisioning_type"
                        name="provisioning_type"
                        class="form-control"
                        data-irm-prov-type-select="create_connector_group"
                        data-irm-text-target-group="create_target_text_group"
                        data-irm-internal-target-group="create_internal_target_group"
                        data-irm-ci-select="ci_id">
                    <?php foreach ($provTypes as $pt): ?>
                        <option value="<?= e($pt->value) ?>"><?= e($pt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-none" id="create_target_text_group">
                <label for="provisioning_target"><?= _e('irm.entitlements.field_target') ?></label>
                <input type="text" id="provisioning_target" name="provisioning_target" class="form-control" placeholder="<?= _e('irm.entitlements.field_target_ph') ?>">
            </div>
            <?php if ($isSystemAdmin): ?>
            <div class="form-group mb-none is-hidden" id="create_internal_target_group">
                <label for="internal_serviceanker_target"><?= _e('irm.entitlements.field_internal_target') ?></label>
                <select id="internal_serviceanker_target" name="internal_serviceanker_target" class="form-control">
                    <option value=""><?= _e('irm.entitlements.field_internal_target_ph') ?></option>
                    <?php if (!empty($serviceAnkerTargets['roles'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_roles') ?>">
                            <?php foreach ($serviceAnkerTargets['roles'] as $rOpt): ?>
                                <option value="<?= e($rOpt['target']) ?>"><?= e($rOpt['label']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($serviceAnkerTargets['service_centers'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_service_centers') ?>">
                            <?php foreach ($serviceAnkerTargets['service_centers'] as $scOpt): ?>
                                <option value="<?= e($scOpt['target']) ?>">
                                    <?= e($scOpt['label']) ?><?= !empty($scOpt['is_confidential']) ? ' ' . _e('irm.entitlements.confidential_suffix') : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($serviceAnkerTargets['groups'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_custom_groups') ?>">
                            <?php foreach ($serviceAnkerTargets['groups'] as $gOpt): ?>
                                <option value="<?= e($gOpt['target']) ?>"><?= e($gOpt['label']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <?php if ($internalConnectorCiId <= 0): ?>
                    <div class="form-hint text-warning"><?= _e('irm.entitlements.internal_unbound_hint') ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="form-group mb-none is-hidden" id="create_connector_group">
                <label for="provisioning_connector_id"><?= _e('irm.entitlements.field_connector') ?></label>
                <select id="provisioning_connector_id" name="provisioning_connector_id" class="form-control">
                    <option value=""><?= _e('irm.entitlements.connector_auto') ?></option>
                    <?php foreach ($webhookConnectors as $conn): ?>
                        <option value="<?= (int) $conn->id ?>" data-ci-id="<?= $conn->ciId !== null ? (int) $conn->ciId : '' ?>">
                            <?= e($conn->name) ?><?= $conn->ciName !== null ? ' (' . e($conn->ciName) . ')' : ' ' . _e('irm.entitlements.connector_global_suffix') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary irm-btn-block"><?= _e('irm.common.btn_create') ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.common.col_entitlement') ?></th>
                    <th><?= _e('irm.common.col_technical_id') ?></th>
                    <th><?= _e('irm.common.col_risk') ?></th>
                    <th><?= _e('irm.common.col_provisioning') ?></th>
                    <th><?= _e('irm.entitlements.col_positions') ?></th>
                    <th><?= _e('irm.entitlements.col_active_holders') ?></th>
                    <?php if ($canManage): ?>
                        <th class="text-right"><?= _e('irm.common.col_actions') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entitlements)): ?>
                    <tr>
                        <td colspan="<?= $canManage ? '8' : '7' ?>" class="empty-cell"><?= _e('irm.entitlements.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($entitlements as $ent): ?>
                        <tr>
                            <td><strong><?= e($ent->ciName ?? '–') ?></strong></td>
                            <td>
                                <strong><?= e($ent->name) ?></strong>
                                <?php if (!$ent->isActive): ?>
                                    <span class="badge badge-neutral"><?= _e('irm.common.status_inactive') ?></span>
                                <?php endif; ?>
                                <?php if ($ent->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($ent->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code class="text-mono"><?= e($ent->identifier) ?></code></td>
                            <td>
                                <span class="badge <?= e($ent->riskLevel->badgeClass()) ?>">
                                    <?= e($ent->riskLevel->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $ent->provisioningType !== \App\Enums\IrmProvisioningType::MANUAL_TICKET ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e($ent->provisioningType->label()) ?>
                                </span>
                                <?php if ($ent->provisioningTarget): ?>
                                    <div class="text-muted text-mono irm-subtext-xs"><?= e($ent->provisioningTarget) ?></div>
                                <?php endif; ?>
                                <?php if ($ent->provisioningConnectorName): ?>
                                    <div class="text-muted irm-subtext-xs"><?= svg_icon('plug') ?> <?= e($ent->provisioningConnectorName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= _e('irm.positions_index.count_badge', ['count' => (int) ($ent->assignedPositionsCount ?? 0)]) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= ($ent->activeUsersCount ?? 0) > 0 ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= _e('irm.entitlements.users_badge', ['count' => (int) ($ent->activeUsersCount ?? 0)]) ?>
                                </span>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-right">
                                    <?php $canEditRow = $ent->provisioningType !== \App\Enums\IrmProvisioningType::INTERNAL_SERVICEANKER || $isSystemAdmin; ?>
                                    <?php if ($canEditRow): ?>
                                        <?php
                                        $entPayload = json_encode([
                                            'id'                        => (int) $ent->id,
                                            'ci_id'                     => (int) $ent->ciId,
                                            'name'                      => $ent->name,
                                            'identifier'                => $ent->identifier,
                                            'description'               => $ent->description ?? '',
                                            'risk_level'                => $ent->riskLevel->value,
                                            'provisioning_type'         => $ent->provisioningType->value,
                                            'provisioning_target'       => $ent->provisioningTarget ?? '',
                                            'provisioning_connector_id' => $ent->provisioningConnectorId !== null ? (string) $ent->provisioningConnectorId : '',
                                            'is_active'                 => $ent->isActive,
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                        ?>
                                        <button type="button"
                                                class="btn btn-xs btn-outline"
                                                data-irm-entitlement-edit="true"
                                                data-entitlement-payload="<?= e((string) $entPayload) ?>">
                                            <?= svg_icon('edit') ?> <?= _e('irm.common.btn_edit') ?>
                                        </button>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('irm.connectors.internal_admin_only_hint') ?></span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($entitlements); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<?php if ($canManage): ?>
<div id="modal-edit-entitlement" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="editEntitlementModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="editEntitlementModalTitle" class="mt-none mb-none"><?= _e('irm.entitlements.modal_edit_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-edit-entitlement" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-entitlement-edit-form" method="POST" action="/irm/entitlements/0" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="edit_ent_name"><?= _e('irm.entitlements.field_name') ?></label>
                <input type="text" id="edit_ent_name" name="name" class="form-control" required>
            </div>

            <div class="form-group mb-none">
                <label for="edit_ent_identifier"><?= _e('irm.entitlements.field_identifier') ?></label>
                <input type="text" id="edit_ent_identifier" name="identifier" class="form-control text-mono" required>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="edit_ent_risk_level"><?= _e('irm.common.col_risk_level') ?></label>
                    <select id="edit_ent_risk_level" name="risk_level" class="form-control">
                        <?php foreach ($riskLevels as $rl): ?>
                            <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="edit_ent_provisioning_type"><?= _e('irm.common.col_provisioning_type') ?></label>
                    <select id="edit_ent_provisioning_type"
                            name="provisioning_type"
                            class="form-control"
                            data-irm-prov-type-select="edit_connector_group"
                            data-irm-text-target-group="edit_target_text_group"
                            data-irm-internal-target-group="edit_internal_target_group">
                        <?php foreach ($provTypes as $pt): ?>
                            <option value="<?= e($pt->value) ?>"><?= e($pt->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none" id="edit_target_text_group">
                <label for="edit_ent_provisioning_target"><?= _e('irm.entitlements.field_target') ?></label>
                <input type="text" id="edit_ent_provisioning_target" name="provisioning_target" class="form-control text-mono">
            </div>

            <?php if ($isSystemAdmin): ?>
            <div class="form-group mb-none is-hidden" id="edit_internal_target_group">
                <label for="edit_ent_internal_serviceanker_target"><?= _e('irm.entitlements.field_internal_target') ?></label>
                <select id="edit_ent_internal_serviceanker_target" name="internal_serviceanker_target" class="form-control">
                    <option value=""><?= _e('irm.entitlements.field_internal_target_ph') ?></option>
                    <?php if (!empty($serviceAnkerTargets['roles'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_roles') ?>">
                            <?php foreach ($serviceAnkerTargets['roles'] as $rOpt): ?>
                                <option value="<?= e($rOpt['target']) ?>"><?= e($rOpt['label']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($serviceAnkerTargets['service_centers'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_service_centers') ?>">
                            <?php foreach ($serviceAnkerTargets['service_centers'] as $scOpt): ?>
                                <option value="<?= e($scOpt['target']) ?>">
                                    <?= e($scOpt['label']) ?><?= !empty($scOpt['is_confidential']) ? ' ' . _e('irm.entitlements.confidential_suffix') : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($serviceAnkerTargets['groups'])): ?>
                        <optgroup label="<?= _e('irm.entitlements.optgroup_custom_groups') ?>">
                            <?php foreach ($serviceAnkerTargets['groups'] as $gOpt): ?>
                                <option value="<?= e($gOpt['target']) ?>"><?= e($gOpt['label']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group mb-none is-hidden" id="edit_connector_group">
                <label for="edit_ent_provisioning_connector_id"><?= _e('irm.entitlements.field_connector') ?></label>
                <select id="edit_ent_provisioning_connector_id" name="provisioning_connector_id" class="form-control">
                    <option value=""><?= _e('irm.entitlements.connector_auto') ?></option>
                    <?php foreach ($webhookConnectors as $conn): ?>
                        <option value="<?= (int) $conn->id ?>" data-ci-id="<?= $conn->ciId !== null ? (int) $conn->ciId : '' ?>">
                            <?= e($conn->name) ?><?= $conn->ciName !== null ? ' (' . e($conn->ciName) . ')' : ' ' . _e('irm.entitlements.connector_global_suffix') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="edit_ent_description"><?= _e('irm.entitlements.field_description') ?></label>
                <textarea id="edit_ent_description" name="description" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="edit_ent_is_active" name="is_active" value="1" checked>
                    <span><?= _e('irm.entitlements.field_is_active') ?></span>
                </label>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-edit-entitlement"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('save') ?> <?= _e('irm.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
