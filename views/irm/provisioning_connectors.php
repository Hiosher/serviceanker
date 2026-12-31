<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmProvisioningConnector> $connectors
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $selectedCiId
 * @var list<\App\Enums\IrmConnectorAuthType> $authTypes
 * @var bool $canManage
 * @var bool|null $isSystemAdmin
 * @var int $entitlementsCount
 */
$isSystemAdmin = (bool) ($isSystemAdmin ?? false);
$csrfToken = \App\Core\Session::getCsrfToken();
$canViewAdminWebhooks = \App\Core\Session::hasPermission('webhook.view')
    || \App\Core\Session::hasPermission('webhook.manage');
?>
<div data-irm-connectors-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-none" aria-label="<?= _e('irm.entitlements.tabs_aria') ?>">
            <a href="/irm/entitlements<?= $selectedCiId !== null ? '?ci_id=' . (int) $selectedCiId : '' ?>" class="data-tab-link">
                <?= svg_icon('shield') ?> <?= _e('irm.entitlements.tab_entitlements', ['count' => (int) $entitlementsCount]) ?>
            </a>
            <a href="/irm/entitlements/connectors" class="data-tab-link active">
                <?= svg_icon('plug') ?> <?= _e('irm.entitlements.tab_connectors', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($connectors)]) ?>
            </a>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canViewAdminWebhooks): ?>
            <a href="/admin/webhooks" class="btn btn-sm btn-outline">
                <?= svg_icon('send') ?> <?= _e('irm.connectors.btn_admin_webhooks') ?>
            </a>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <button type="button" class="btn btn-sm btn-primary" data-modal-open="modal-irm-connector" data-irm-connector-create="true">
                <?= svg_icon('plus') ?> <?= _e('irm.connectors.btn_new') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="GET" action="/irm/entitlements/connectors" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="connector_ci_filter"><?= _e('irm.common.col_ci') ?></label>
            <select id="connector_ci_filter" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('irm.connectors.filter_all_cis') ?></option>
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
                <a href="/irm/entitlements/connectors" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php $connectorsTotal = isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($connectors); ?>
<div class="card mb-lg<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header flex-between">
        <h2><?= _e('irm.connectors.list_heading', ['count' => $connectorsTotal]) ?></h2>
        <span class="badge badge-neutral"><?= _e('irm.connectors.count_badge', ['count' => $connectorsTotal]) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.connectors.col_name_url') ?></th>
                    <th><?= _e('irm.connectors.col_ci') ?></th>
                    <th><?= _e('irm.connectors.col_auth') ?></th>
                    <th><?= _e('irm.connectors.col_last_test') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($connectors)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell"><?= _e('irm.connectors.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($connectors as $conn): ?>
                        <?php $isInternal = $conn->isInternalServiceAnker(); ?>
                        <tr>
                            <td>
                                <div class="inline-cluster gap-xs">
                                    <?php if ($isInternal): ?>
                                        <?= svg_icon('anchor') ?>
                                    <?php endif; ?>
                                    <strong><?= e($conn->name) ?></strong>
                                    <?php if ($isInternal): ?>
                                        <span class="badge badge-info"><?= _e('irm.connectors.badge_system_builtin') ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted text-mono irm-subtext-xs">
                                    <?php if ($isInternal): ?>
                                        <?= e($conn->connectorType->label()) ?> · <?= e($conn->targetUrl) ?>
                                    <?php else: ?>
                                        <?= e($conn->httpMethod) ?> <?= e($conn->targetUrl) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($conn->ciId !== null && $conn->ciName !== null): ?>
                                    <a href="<?= safe_href('/cmdb/' . (int) $conn->ciId) ?>">
                                        <strong><?= e($conn->ciName) ?></strong>
                                    </a>
                                    <?php if ($conn->ciNumber): ?>
                                        <div class="text-muted text-mono irm-subtext-xs"><?= e($conn->ciNumber) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($isInternal): ?>
                                    <span class="badge badge-warning"><?= _e('irm.connectors.scope_unbound_ci') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('irm.connectors.scope_global') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isInternal): ?>
                                    <span class="badge badge-neutral"><?= _e('irm.connectors.badge_internal_auth') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-info"><?= e($conn->authType->label()) ?></span>
                                    <?php if ($conn->authHeaderName): ?>
                                        <div class="text-muted text-mono irm-subtext-xs"><?= e($conn->authHeaderName) ?></div>
                                    <?php endif; ?>
                                    <?php if ($conn->hasSecret()): ?>
                                        <div class="irm-subtext-xs">
                                            <span class="badge badge-success"><?= _e('irm.connectors.secret_configured') ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($conn->lastTestedAt !== null): ?>
                                    <span class="badge <?= $conn->lastTestStatus === 'ok' ? 'badge-success' : 'badge-danger' ?>">
                                        <?= $conn->lastTestStatus === 'ok' ? _e('irm.connectors.test_status_ok') : _e('irm.connectors.test_status_error') ?>
                                    </span>
                                    <div class="text-muted text-mono irm-subtext-xs"><?= e(format_datetime($conn->lastTestedAt, true)) ?></div>
                                    <?php if ($conn->lastTestMessage): ?>
                                        <div class="text-muted irm-subtext-xs"><?= e($conn->lastTestMessage) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.connectors.test_never') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $conn->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= $conn->isActive ? _e('irm.common.status_active') : _e('irm.common.status_inactive') ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if ($isInternal): ?>
                                    <?php if ($isSystemAdmin): ?>
                                        <?php
                                        $internalPayload = json_encode([
                                            'id'        => (int) $conn->id,
                                            'name'      => $conn->name,
                                            'ci_id'     => $conn->ciId !== null ? (string) $conn->ciId : '',
                                            'is_active' => $conn->isActive,
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                        ?>
                                        <div class="action-group">
                                            <button type="button"
                                                    class="btn btn-xs btn-outline"
                                                    data-irm-internal-connector-edit="true"
                                                    data-connector-payload="<?= e((string) $internalPayload) ?>">
                                                <?= svg_icon('edit') ?> <?= _e('irm.connectors.btn_configure_internal') ?>
                                            </button>
                                            <form method="POST" action="/irm/entitlements/connectors/<?= (int) $conn->id ?>/test" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-xs btn-outline"><?= svg_icon('check-circle') ?> <?= _e('irm.connectors.btn_test') ?></button>
                                            </form>
                                            <form method="POST" action="/irm/entitlements/connectors/<?= (int) $conn->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-xs btn-outline"<?= (!$conn->isActive && $conn->ciId === null) ? ' disabled' : '' ?>>
                                                    <?= $conn->isActive ? _e('irm.connectors.btn_deactivate') : _e('irm.connectors.btn_activate') ?>
                                                </button>
                                            </form>
                                            <?php if ($conn->ciId !== null): ?>
                                                <form method="POST"
                                                      action="/irm/entitlements/connectors/sync-serviceanker-catalog"
                                                      class="inline-form"
                                                      data-confirm="<?= _e('irm.entitlements.sync_catalog_confirm') ?>"
                                                      data-confirm-title="<?= _e('irm.entitlements.sync_catalog_confirm_title') ?>"
                                                      data-confirm-type="info"
                                                      data-confirm-btn="<?= _e('irm.connectors.btn_sync_catalog') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="return_to" value="connectors">
                                                    <button type="submit" class="btn btn-xs btn-outline">
                                                        <?= svg_icon('refresh-cw') ?> <?= _e('irm.connectors.btn_sync_catalog') ?>
                                                    </button>
                                                </form>
                                                <a href="<?= safe_href('/irm/actual-entitlements?ci_id=' . (int) $conn->ciId . '#live-serviceanker-snapshot') ?>" class="btn btn-xs btn-outline">
                                                    <?= svg_icon('database') ?> <?= _e('irm.connectors.btn_live_snapshot') ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('irm.connectors.internal_admin_only_hint') ?></span>
                                    <?php endif; ?>
                                <?php elseif ($canManage): ?>
                                    <?php
                                    $connPayload = json_encode([
                                        'id'               => (int) $conn->id,
                                        'name'             => $conn->name,
                                        'ci_id'            => $conn->ciId !== null ? (string) $conn->ciId : '',
                                        'target_url'       => $conn->targetUrl,
                                        'http_method'      => $conn->httpMethod,
                                        'auth_type'        => $conn->authType->value,
                                        'auth_header_name' => $conn->authHeaderName ?? '',
                                        'has_secret'       => $conn->hasSecret(),
                                        'timeout_seconds'  => $conn->timeoutSeconds,
                                        'is_active'        => $conn->isActive,
                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                    ?>
                                    <div class="action-group">
                                        <button type="button"
                                                class="btn btn-xs btn-outline"
                                                data-irm-connector-edit="true"
                                                data-connector-payload="<?= e((string) $connPayload) ?>">
                                            <?= svg_icon('edit') ?> <?= _e('irm.common.btn_edit') ?>
                                        </button>
                                        <form method="POST" action="/irm/entitlements/connectors/<?= (int) $conn->id ?>/test" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline"><?= svg_icon('send') ?> <?= _e('irm.connectors.btn_test') ?></button>
                                        </form>
                                        <form method="POST" action="/irm/entitlements/connectors/<?= (int) $conn->id ?>/toggle" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline">
                                                <?= $conn->isActive ? _e('irm.connectors.btn_deactivate') : _e('irm.connectors.btn_activate') ?>
                                            </button>
                                        </form>
                                        <form method="POST"
                                              action="/irm/entitlements/connectors/<?= (int) $conn->id ?>/delete"
                                              class="inline-form"
                                              data-confirm="<?= _e('irm.connectors.delete_confirm', ['name' => $conn->name]) ?>"
                                              data-confirm-title="<?= _e('irm.connectors.delete_confirm_title') ?>"
                                              data-confirm-type="danger"
                                              data-confirm-btn="<?= _e('irm.common.btn_delete') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline text-danger">
                                                <?= svg_icon('trash') ?> <?= _e('irm.common.btn_delete') ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($connectors);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<details class="card irm-payload-details">
    <summary class="card-header">
        <strong><?= svg_icon('code') ?> <?= _e('irm.connectors.payload_hint_title') ?></strong>
    </summary>
    <div class="card-body">
        <pre class="adm-wh-code-block text-mono">{
  "event": "irm.provisioning.grant",
  "queue_item_id": 42,
  "action": "grant",
  "ci": { "id": 12, "name": "SAP ERP" },
  "user": { "id": 7, "name": "Max Mustermann", "email": "max@example.org", "ldap_dn": null },
  "entitlement": { "name": "Buchhalter", "identifier": "SAP_FIN_ACC", "provisioning_target": "ROLE_FIN_ACC" },
  "timestamp": "2026-12-22T10:00:00+00:00"
}</pre>
    </div>
</details>

<?php if ($canManage): ?>
<div id="modal-irm-connector" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmConnectorModalTitle">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 id="irmConnectorModalTitle"
                class="mt-none mb-none"
                data-title-create="<?= _e('irm.connectors.modal_create_title') ?>"
                data-title-edit="<?= _e('irm.connectors.modal_edit_title') ?>">
                <?= _e('irm.connectors.modal_create_title') ?>
            </h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-connector" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-connector-form" method="POST" action="/irm/entitlements/connectors" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="conn_name"><?= _e('irm.connectors.field_name') ?></label>
                    <input type="text" id="conn_name" name="name" class="form-control" placeholder="<?= _e('irm.connectors.field_name_ph') ?>" required>
                </div>

                <div class="form-group mb-none">
                    <label for="conn_ci_id"><?= _e('irm.connectors.field_ci') ?></label>
                    <select id="conn_ci_id" name="ci_id" class="form-control" data-default-ci="<?= $selectedCiId !== null ? (int) $selectedCiId : '' ?>">
                        <option value=""><?= _e('irm.connectors.field_ci_global') ?></option>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                                <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="conn_target_url"><?= _e('irm.connectors.field_target_url') ?></label>
                <input type="url" id="conn_target_url" name="target_url" class="form-control text-mono" placeholder="<?= _e('irm.connectors.field_target_url_ph') ?>" required>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="conn_http_method"><?= _e('irm.connectors.field_http_method') ?></label>
                    <select id="conn_http_method" name="http_method" class="form-control">
                        <option value="POST">POST</option>
                        <option value="PUT">PUT</option>
                        <option value="PATCH">PATCH</option>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="conn_timeout_seconds"><?= _e('irm.connectors.field_timeout') ?></label>
                    <input type="number" id="conn_timeout_seconds" name="timeout_seconds" class="form-control" min="2" max="30" value="10">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="conn_auth_type"><?= _e('irm.connectors.field_auth_type') ?></label>
                    <select id="conn_auth_type" name="auth_type" class="form-control">
                        <?php foreach ($authTypes as $at): ?>
                            <option value="<?= e($at->value) ?>"><?= e($at->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none is-hidden" id="conn_auth_header_group">
                    <label for="conn_auth_header_name"><?= _e('irm.connectors.field_auth_header') ?></label>
                    <input type="text" id="conn_auth_header_name" name="auth_header_name" class="form-control text-mono" placeholder="<?= _e('irm.connectors.field_auth_header_ph') ?>">
                </div>
            </div>

            <div class="form-group mb-none is-hidden" id="conn_auth_secret_group">
                <label for="conn_auth_secret"><?= _e('irm.connectors.field_auth_secret') ?></label>
                <input type="password"
                       id="conn_auth_secret"
                       name="auth_secret"
                       class="form-control text-mono"
                       autocomplete="new-password"
                       data-placeholder-create="<?= _e('irm.connectors.field_auth_secret_ph') ?>"
                       data-placeholder-edit="<?= _e('irm.connectors.field_auth_secret_edit_ph') ?>"
                       placeholder="<?= _e('irm.connectors.field_auth_secret_ph') ?>">
            </div>

            <div class="form-group mb-none" id="conn_active_group">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="conn_is_active" name="is_active" value="1" checked>
                    <span><?= _e('irm.connectors.field_is_active') ?></span>
                </label>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-connector"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('save') ?> <?= _e('irm.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isSystemAdmin): ?>
<div id="modal-irm-internal-connector" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmInternalConnectorModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmInternalConnectorModalTitle" class="mt-none mb-none">
                <?= _e('irm.connectors.modal_internal_edit_title') ?>
            </h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-internal-connector" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-internal-connector-form" method="POST" action="/irm/entitlements/connectors/0" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="internal_conn_name"><?= _e('irm.connectors.field_name') ?></label>
                <input type="text" id="internal_conn_name" name="name" class="form-control" required>
            </div>

            <div class="form-group mb-none">
                <label for="internal_conn_ci_id"><?= _e('irm.connectors.field_internal_ci') ?></label>
                <select id="internal_conn_ci_id" name="ci_id" class="form-control">
                    <option value=""><?= _e('irm.connectors.field_internal_ci_none') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>">
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-hint"><?= _e('irm.connectors.internal_ci_hint') ?></div>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="internal_conn_is_active" name="is_active" value="1">
                    <span><?= _e('irm.connectors.field_is_active') ?></span>
                </label>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-internal-connector"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('save') ?> <?= _e('irm.common.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
