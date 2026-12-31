<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\WebhookSubscription> $subscriptions
 * @var list<\App\Models\MonitoringApiToken> $tokens
 * @var list<\App\Models\WebhookQueueItem> $queueItems
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Enums\CiType>|null $ciTypes
 * @var string $queueFilter
 */
use App\Core\Session;

$ciTypes = $ciTypes ?? \App\Enums\CiType::cases();

$canManage = Session::hasPermission('webhook.manage') && !is_revisor();
$newMonitoringToken = Session::getFlash('new_monitoring_token');
$csrfToken = Session::getCsrfToken();
$activeTab = isset($initialActiveTab) && is_string($initialActiveTab)
    ? $initialActiveTab
    : ($queueFilter !== '' ? 'queue-tab' : 'sub-tab');
$queueTotalCount = isset($queuePagination) && $queuePagination instanceof \App\DTOs\PaginationDto
    ? $queuePagination->totalItems
    : count($queueItems);
?>
<div id="webhooks-admin-root" data-admin-integrations="true" data-initial-tab="<?= e($activeTab) ?>">
    <div class="page-toolbar">
        <div class="page-toolbar-right action-group">
            <?php if (!empty($canViewIrmConnectors)): ?>
                <a href="/irm/entitlements/connectors" class="btn btn-outline btn-sm">
                    <?= svg_icon('plug') ?> <?= _e('admin_settings.webhooks.irm_connectors_btn') ?>
                </a>
            <?php endif; ?>
            <a href="/admin/webhooks" class="btn btn-outline btn-sm">
                <?= svg_icon('refresh') ?> <?= _e('admin_settings.common.refresh') ?>
            </a>
        </div>
    </div>

    <?php if ($newMonitoringToken): ?>
        <div class="alert alert-warning mb-lg">
            <div class="adm-int-secret-title">
                <?= svg_icon('warning') ?>
                <strong><?= _e('admin_settings.webhooks.new_token_alert_title') ?></strong>
            </div>
            <p class="adm-int-secret-desc">
                <?= _e('admin_settings.webhooks.new_token_alert_desc') ?>
            </p>
            <div class="adm-int-copy-line">
                <input type="text" id="new_token_field" class="form-control text-mono text-bold adm-int-secret-input" value="<?= e((string) $newMonitoringToken) ?>" readonly>
                <button type="button" class="btn btn-secondary" data-copy-target="new_token_field">
                    <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                </button>
            </div>
            <small class="form-hint text-muted adm-int-secret-hint">
                <?= _e('admin_settings.webhooks.new_token_header_prefix') ?> <code class="adm-int-code-chip text-mono">X-API-Key: <?= e((string) $newMonitoringToken) ?></code> <?= _e('admin_settings.webhooks.new_token_header_or') ?> <code class="adm-int-code-chip text-mono">Authorization: Bearer <?= e((string) $newMonitoringToken) ?></code>
            </small>
        </div>
    <?php endif; ?>

    <div class="adm-wh-tabs mb-lg" role="tablist">
        <button type="button"
                class="adm-wh-tab-btn<?= $activeTab === 'sub-tab' ? ' active' : '' ?>"
                role="tab"
                data-wh-tab="sub-tab"
                aria-selected="<?= $activeTab === 'sub-tab' ? 'true' : 'false' ?>">
            <?= svg_icon('send') ?> <?= _e('admin_settings.webhooks.tab_outbound', ['count' => count($subscriptions)]) ?>
        </button>
        <button type="button"
                class="adm-wh-tab-btn"
                role="tab"
                data-wh-tab="token-tab"
                aria-selected="false">
            <?= svg_icon('key') ?> <?= _e('admin_settings.webhooks.tab_inbound', ['count' => count($tokens)]) ?>
        </button>
        <button type="button"
                class="adm-wh-tab-btn<?= $activeTab === 'queue-tab' ? ' active' : '' ?>"
                role="tab"
                data-wh-tab="queue-tab"
                aria-selected="<?= $activeTab === 'queue-tab' ? 'true' : 'false' ?>">
            <?= svg_icon('list') ?> <?= _e('admin_settings.webhooks.tab_queue', ['count' => $queueTotalCount]) ?>
        </button>
    </div>

    <!-- Tab 1: Ausgehende Webhook-Abonnements -->
    <div id="sub-tab" class="adm-wh-tab-pane<?= $activeTab === 'sub-tab' ? '' : ' is-hidden' ?>">
        <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_webhooks_subs">
            <div class="card-header flex-between">
                <h3><?= _e('admin_settings.webhooks.subscriptions_heading') ?></h3>
                <div class="action-group">
                    <span class="badge badge-neutral"><?= (int) count($subscriptions) ?></span>
                    <?php if ($canManage): ?>
                        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-webhook">
                            <?= svg_icon('plus') ?> <?= _e('admin_settings.webhooks.new_webhook_btn') ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
                <div class="card-body p-none">
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.common.name') ?></th>
                                    <th><?= _e('admin_settings.webhooks.col_format') ?></th>
                                    <th><?= _e('admin_settings.webhooks.col_events') ?></th>
                                    <th><?= _e('admin_settings.common.service_center') ?></th>
                                    <th><?= _e('admin_settings.common.status') ?></th>
                                    <th class="text-right"><?= _e('admin_settings.common.actions') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($subscriptions)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">
                                            <?= _e('admin_settings.webhooks.subscriptions_empty') ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($subscriptions as $sub): ?>
                                        <tr>
                                            <td>
                                                <strong><?= e($sub->name) ?></strong>
                                                <div class="text-muted text-mono adm-wh-url">
                                                    <?= e($sub->httpMethod) ?> <?= e($sub->targetUrl) ?>
                                                </div>
                                                <?php if ($sub->secretToken): ?>
                                                    <span class="badge badge-success" title="<?= _e('admin_settings.webhooks.signed_title') ?>"><?= _e('admin_settings.webhooks.signed_badge') ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-info"><?= e($sub->payloadFormat->label()) ?></span>
                                            </td>
                                            <td>
                                                <div class="adm-int-badge-wrap">
                                                    <?php foreach ($sub->subscribedEvents as $ev): ?>
                                                        <span class="badge badge-neutral text-mono"><?= e((string) $ev) ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?= e($sub->serviceCenterName ?? __('admin_settings.webhooks.all_centers_fallback')) ?>
                                            </td>
                                            <td>
                                                <?php if ($sub->isActive): ?>
                                                    <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right">
                                                <?php if ($canManage): ?>
                                                    <?php
                                                    $webhookEditPayload = json_encode([
                                                        'id'                       => (int) $sub->id,
                                                        'name'                     => $sub->name,
                                                        'target_url'               => $sub->targetUrl,
                                                        'payload_format'           => $sub->payloadFormat->value,
                                                        'filter_service_center_id' => $sub->filterServiceCenterId !== null ? (string) $sub->filterServiceCenterId : '',
                                                        'subscribed_events'        => $sub->subscribedEvents,
                                                        'is_active'                => $sub->isActive,
                                                        'has_secret'               => !empty($sub->secretToken),
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                                    ?>
                                                    <div class="action-group">
                                                        <button type="button"
                                                                class="btn btn-outline btn-sm"
                                                                data-webhook-edit="true"
                                                                data-webhook-payload="<?= e((string) $webhookEditPayload) ?>">
                                                            <?= svg_icon('edit') ?> <?= _e('admin_settings.common.edit') ?>
                                                        </button>
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/test" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm" title="<?= _e('admin_settings.webhooks.test_btn_title') ?>">
                                                                <?= _e('admin_settings.webhooks.test_btn') ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm">
                                                                <?= $sub->isActive ? _e('admin_settings.common.deactivate') : _e('admin_settings.common.activate') ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/delete" class="inline-form" data-confirm="<?= _e('admin_settings.webhooks.delete_sub_confirm') ?>" data-confirm-title="<?= _e('admin_settings.webhooks.delete_sub_title') ?>">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm"><?= _e('admin_settings.common.delete') ?></button>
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
            </div>
            <?php
            $tableFooterTotal = count($subscriptions);
            $tableFooterKey = 'admin_webhooks_subs';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
        </div>
    </div>

    <!-- Tab 2: Eingehende Monitoring-Trigger & REST-Tokens -->
    <div id="token-tab" class="adm-wh-tab-pane is-hidden">
        <div class="form-stack mb-lg">
            <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_webhooks_tokens">
                <div class="card-header flex-between">
                    <h3><?= _e('admin_settings.webhooks.tokens_heading') ?></h3>
                    <div class="action-group">
                        <span class="badge badge-neutral"><?= (int) count($tokens) ?></span>
                        <?php if ($canManage): ?>
                            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-monitoring-token">
                                <?= svg_icon('plus') ?> <?= _e('admin_settings.webhooks.new_token_btn') ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body p-none">
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.webhooks.col_system') ?></th>
                                    <th><?= _e('admin_settings.webhooks.col_token_hash') ?></th>
                                    <th><?= _e('admin_settings.common.service_center') ?></th>
                                    <th><?= _e('admin_settings.webhooks.col_cmdb_scope') ?></th>
                                    <th><?= _e('admin_settings.webhooks.col_last_used') ?></th>
                                    <th><?= _e('admin_settings.common.status') ?></th>
                                    <th class="text-right"><?= _e('admin_settings.common.actions') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tokens)): ?>
                                    <tr>
                                        <td colspan="7" class="empty-cell">
                                            <?= _e('admin_settings.webhooks.tokens_empty') ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($tokens as $tok): ?>
                                        <tr>
                                            <td><strong><?= e($tok->name) ?></strong></td>
                                            <td>
                                                <code class="adm-int-code-chip text-mono"><?= e(substr($tok->tokenHash, 0, 12)) ?>...</code>
                                            </td>
                                            <td><?= e($tok->serviceCenterName ?? __('admin_settings.webhooks.default_center_it')) ?></td>
                                            <td>
                                                <div class="adm-int-badge-wrap">
                                                    <?php if (!$tok->allowCmdbAutoLink): ?>
                                                        <span class="badge badge-warning"><?= _e('admin_settings.webhooks.badge_cmdb_link_off') ?></span>
                                                    <?php elseif (empty($tok->allowedCiTypes) && empty($tok->allowedLocations) && empty($tok->allowedCiNumberPrefixes)): ?>
                                                        <span class="badge badge-neutral"><?= _e('admin_settings.webhooks.badge_cmdb_link_all') ?></span>
                                                    <?php else: ?>
                                                        <?php foreach ($tok->allowedCiTypes ?? [] as $ctSlug): ?>
                                                            <span class="badge badge-info"><?= e($ctSlug) ?></span>
                                                        <?php endforeach; ?>
                                                        <?php foreach ($tok->allowedLocations ?? [] as $loc): ?>
                                                            <span class="badge badge-info"><?= e($loc) ?></span>
                                                        <?php endforeach; ?>
                                                        <?php foreach ($tok->allowedCiNumberPrefixes ?? [] as $pref): ?>
                                                            <span class="badge badge-info text-mono"><?= e($pref) ?>*</span>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-mono">
                                                <?= $tok->lastUsedAt ? e(format_datetime($tok->lastUsedAt)) : '<span class="text-muted">' . _e('admin_settings.common.never') . '</span>' ?>
                                            </td>
                                            <td>
                                                <?php if ($tok->isActive): ?>
                                                    <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right">
                                                <?php if ($canManage): ?>
                                                    <div class="action-group">
                                                        <form method="post" action="/admin/webhooks/tokens/<?= (int) $tok->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm">
                                                                <?= $tok->isActive ? _e('admin_settings.common.deactivate') : _e('admin_settings.common.activate') ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/tokens/<?= (int) $tok->id ?>/delete" class="inline-form" data-confirm="<?= _e('admin_settings.webhooks.delete_token_confirm') ?>" data-confirm-title="<?= _e('admin_settings.webhooks.delete_token_title') ?>">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm"><?= _e('admin_settings.common.delete') ?></button>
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
                </div>
                <?php
                $tableFooterTotal = count($tokens);
                $tableFooterKey = 'admin_webhooks_tokens';
                require __DIR__ . '/../partials/table_footer.php';
                ?>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3><?= _e('admin_settings.webhooks.rest_api_heading') ?></h3>
                </div>
                <div class="card-body">
                    <p class="mt-none text-muted adm-int-subtext">
                        <?= _e('admin_settings.webhooks.rest_api_desc') ?>
                    </p>
                    <pre class="adm-wh-code-block text-mono">POST /api/v1/inbound/monitoring-alert
Headers: X-API-Key: &lt;TOKEN&gt; | Content-Type: application/json</pre>
                    <strong class="adm-int-subtext"><?= _e('admin_settings.webhooks.rest_api_example_label') ?></strong>
                    <pre class="adm-wh-code-block text-mono">{
  "alert_id": "ZBX-102934",
  "title": "<?= _e('admin_settings.webhooks.rest_api_example_title') ?>",
  "description": "<?= _e('admin_settings.webhooks.rest_api_example_description') ?>",
  "severity": "critical",
  "host": "srv-db-01",
  "status": "problem"
}</pre>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 3: Webhook-Warteschlange & Protokoll -->
    <div id="queue-tab" class="adm-wh-tab-pane<?= $activeTab === 'queue-tab' ? '' : ' is-hidden' ?>">
        <div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($queuePagination) && $queuePagination instanceof \App\DTOs\PaginationDto ? $queuePagination->fullscreenKey() : 'queue-tab') ?>">
            <div class="card-header flex-between">
                <h3><?= _e('admin_settings.webhooks.queue_heading') ?></h3>
                <div class="action-group">
                    <a href="/admin/webhooks?tab=queue&amp;queue_status=" class="btn btn-sm <?= $queueFilter === '' ? 'btn-secondary' : 'btn-outline' ?>"><?= _e('admin_settings.webhooks.filter_all') ?></a>
                    <a href="/admin/webhooks?tab=queue&amp;queue_status=queued" class="btn btn-sm <?= $queueFilter === 'queued' ? 'btn-secondary' : 'btn-outline' ?>"><?= _e('admin_settings.webhooks.filter_queued') ?></a>
                    <a href="/admin/webhooks?tab=queue&amp;queue_status=failed" class="btn btn-sm <?= $queueFilter === 'failed' ? 'btn-secondary' : 'btn-outline' ?>"><?= _e('admin_settings.webhooks.filter_failed') ?></a>
                    <a href="/admin/webhooks?tab=queue&amp;queue_status=success" class="btn btn-sm <?= $queueFilter === 'success' ? 'btn-secondary' : 'btn-outline' ?>"><?= _e('admin_settings.webhooks.filter_success') ?></a>
                </div>
            </div>
            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.webhooks.col_id') ?></th>
                                <th><?= _e('admin_settings.webhooks.col_event_target') ?></th>
                                <th><?= _e('admin_settings.common.status') ?></th>
                                <th><?= _e('admin_settings.webhooks.col_attempts') ?></th>
                                <th><?= _e('admin_settings.webhooks.col_http_code') ?></th>
                                <th><?= _e('admin_settings.webhooks.col_timestamp') ?></th>
                                <th><?= _e('admin_settings.webhooks.col_message') ?></th>
                                <th class="text-right"><?= _e('admin_settings.common.action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($queueItems)): ?>
                                <tr>
                                    <td colspan="8" class="empty-cell">
                                        <?= _e('admin_settings.webhooks.queue_empty') ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($queueItems as $q): ?>
                                    <tr>
                                        <td class="text-mono">#<?= (int) $q->id ?></td>
                                        <td>
                                            <strong><?= e($q->eventName) ?></strong>
                                            <div class="text-muted text-mono adm-int-subtext">
                                                <?= e($q->subscriptionName ?? __('admin_settings.webhooks.subscription_fallback', ['id' => $q->subscriptionId])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge <?= e($q->status->badgeClass()) ?>">
                                                <?= e($q->status->label()) ?>
                                            </span>
                                        </td>
                                        <td class="text-mono"><?= (int) $q->attempts ?></td>
                                        <td>
                                            <?php if ($q->lastHttpCode): ?>
                                                <code class="adm-int-code-chip text-mono"><?= (int) $q->lastHttpCode ?></code>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-mono adm-int-subtext">
                                            <div><span class="text-muted"><?= _e('admin_settings.webhooks.queue_scheduled') ?></span> <?= e(format_datetime($q->scheduledAt, true)) ?></div>
                                            <?php if ($q->deliveredAt): ?>
                                                <div><span class="text-success"><?= _e('admin_settings.webhooks.queue_delivered') ?></span> <?= e(format_datetime($q->deliveredAt, true)) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($q->lastError): ?>
                                                <span class="text-danger adm-wh-error-ellipsis" title="<?= e($q->lastError) ?>">
                                                    <?= e($q->lastError) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right">
                                            <?php if ($canManage && $q->status->value === 'failed'): ?>
                                                <form method="post" action="/admin/webhooks/queue/<?= (int) $q->id ?>/retry" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm"><?= _e('admin_settings.webhooks.retry_btn') ?></button>
                                                </form>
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
            </div>
            <?php
            $pagination = $queuePagination ?? null;
            $paginationItemCount = count($queueItems);
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>
    </div>

    <?php if ($canManage): ?>
        <!-- Modal: Webhook anlegen / bearbeiten (F-094) -->
        <div id="modal-create-webhook" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createWebhookModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="createWebhookModalTitle"
                        class="mt-none mb-none"
                        data-title-create="<?= _e('admin_settings.webhooks.modal_webhook_title') ?>"
                        data-title-edit="<?= _e('admin_settings.webhooks.modal_webhook_edit_title') ?>">
                        <?= _e('admin_settings.webhooks.modal_webhook_title') ?>
                    </h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-webhook" aria-label="<?= _e('admin_settings.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="webhook-subscription-form" method="post" action="/admin/webhooks" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="sub_name"><?= _e('admin_settings.common.name_required') ?></label>
                        <input type="text" id="sub_name" name="name" class="form-control" placeholder="<?= _e('admin_settings.webhooks.webhook_name_placeholder') ?>" required>
                    </div>

                    <div class="form-group mb-none">
                        <label for="sub_url"><?= _e('admin_settings.webhooks.target_url_label') ?></label>
                        <input type="url" id="sub_url" name="target_url" class="form-control text-mono" placeholder="https://outlook.office.com/webhook/..." required>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="payload_format"><?= _e('admin_settings.webhooks.format_label') ?></label>
                            <select id="payload_format" name="payload_format" class="form-control">
                                <option value="ms_teams"><?= _e('admin_settings.webhooks.format_ms_teams') ?></option>
                                <option value="slack"><?= _e('admin_settings.webhooks.format_slack') ?></option>
                                <option value="generic_json" selected><?= _e('admin_settings.webhooks.format_json') ?></option>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="filter_center"><?= _e('admin_settings.webhooks.filter_center_label') ?></label>
                            <select id="filter_center" name="filter_service_center_id" class="form-control">
                                <option value=""><?= _e('admin_settings.common.all_service_centers') ?></option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="secret_token"><?= _e('admin_settings.webhooks.secret_token_label') ?></label>
                        <input type="text"
                               id="secret_token"
                               name="secret_token"
                               class="form-control text-mono"
                               data-placeholder-create="<?= _e('admin_settings.webhooks.secret_token_placeholder') ?>"
                               data-placeholder-edit="<?= _e('admin_settings.webhooks.secret_token_edit_placeholder') ?>"
                               placeholder="<?= _e('admin_settings.webhooks.secret_token_placeholder') ?>">
                    </div>

                    <div id="webhook-active-group" class="form-group mb-none is-hidden">
                        <label class="checkbox-label">
                            <input type="checkbox" id="webhook_is_active" name="is_active" value="1" checked>
                            <span><?= _e('admin_settings.common.active') ?></span>
                        </label>
                    </div>

                    <div class="form-group mb-none">
                        <label><?= _e('admin_settings.webhooks.events_label') ?></label>
                        <div class="adm-wh-events-grid">
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="ticket.created" checked>
                                <span>ticket.created</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="ticket.status_changed" checked>
                                <span>ticket.status_changed</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="ticket.transferred">
                                <span>ticket.transferred</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="ticket.reclassified">
                                <span>ticket.reclassified</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="sla.breached" checked>
                                <span>sla.breached</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="approval.requested">
                                <span>approval.requested</span>
                            </label>
                            <label class="radio-inline-label">
                                <input type="checkbox" name="subscribed_events[]" value="*">
                                <span><?= _e('admin_settings.webhooks.all_events_option') ?></span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-webhook"><?= _e('admin_settings.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary"><?= _e('admin_settings.webhooks.save_webhook_btn') ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Neuer Monitoring-Token -->
        <div id="modal-create-monitoring-token" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createMonitoringTokenModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="createMonitoringTokenModalTitle" class="mt-none mb-none"><?= _e('admin_settings.webhooks.modal_token_title') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-monitoring-token" aria-label="<?= _e('admin_settings.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/webhooks/tokens" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="tok_name"><?= _e('admin_settings.webhooks.system_label') ?></label>
                        <input type="text" id="tok_name" name="name" class="form-control" placeholder="<?= _e('admin_settings.webhooks.system_placeholder') ?>" required>
                    </div>

                    <div class="form-group mb-none">
                        <label for="tok_center"><?= _e('admin_settings.common.service_center') ?></label>
                        <select id="tok_center" name="default_service_center_id" class="form-control">
                            <option value=""><?= _e('admin_settings.webhooks.default_center_option') ?></option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-none">
                        <input type="hidden" name="allow_cmdb_auto_link" value="0">
                        <label class="checkbox-label">
                            <input type="checkbox" name="allow_cmdb_auto_link" value="1" checked>
                            <span><?= _e('admin_settings.webhooks.field_allow_cmdb_auto_link') ?></span>
                        </label>
                        <small class="form-hint text-muted"><?= _e('admin_settings.webhooks.field_allow_cmdb_auto_link_hint') ?></small>
                    </div>

                    <div class="form-group mb-none">
                        <label><?= _e('admin_settings.webhooks.field_allowed_ci_types') ?></label>
                        <div class="adm-int-check-pills">
                            <?php foreach ($ciTypes as $ct): ?>
                                <label class="adm-int-check-pill">
                                    <input type="checkbox" name="allowed_ci_types[]" value="<?= e($ct->value) ?>">
                                    <span><?= e($ct->label()) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="tok_locations"><?= _e('admin_settings.webhooks.field_allowed_locations') ?></label>
                            <input type="text" id="tok_locations" name="allowed_locations" class="form-control" placeholder="<?= _e('admin_settings.webhooks.field_allowed_locations_ph') ?>">
                        </div>
                        <div class="form-group mb-none">
                            <label for="tok_prefixes"><?= _e('admin_settings.webhooks.field_allowed_prefixes') ?></label>
                            <input type="text" id="tok_prefixes" name="allowed_ci_number_prefixes" class="form-control text-mono" placeholder="<?= _e('admin_settings.webhooks.field_allowed_prefixes_ph') ?>">
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-monitoring-token"><?= _e('admin_settings.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('key') ?> <?= _e('admin_settings.webhooks.create_token_btn') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
