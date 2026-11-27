<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\WebhookSubscription> $subscriptions
 * @var list<\App\Models\MonitoringApiToken> $tokens
 * @var list<\App\Models\WebhookQueueItem> $queueItems
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var string $queueFilter
 */
use App\Core\Session;

$canManage = Session::hasPermission('webhook.manage') && Session::get('role_slug') !== 'revisor';
$newMonitoringToken = Session::getFlash('new_monitoring_token');
$csrfToken = Session::getCsrfToken();
$activeTab = $queueFilter !== '' ? 'queue-tab' : 'sub-tab';
?>
<div id="webhooks-admin-root" data-admin-integrations="true" data-initial-tab="<?= e($activeTab) ?>">
    <div class="page-toolbar">
        <div class="page-toolbar-right action-group">
            <a href="/admin/webhooks" class="btn btn-outline btn-sm">
                <?= svg_icon('refresh') ?> Aktualisieren
            </a>
        </div>
    </div>

    <?php if ($newMonitoringToken): ?>
        <div class="alert alert-warning mb-lg">
            <div class="adm-int-secret-title">
                <?= svg_icon('warning') ?>
                <strong>Neuer Monitoring-API-Token</strong>
            </div>
            <p class="adm-int-secret-desc">
                Kopiere diesen Token jetzt. Er wird danach nicht mehr angezeigt.
            </p>
            <div class="adm-int-copy-line">
                <input type="text" id="new_token_field" class="form-control text-mono fw-bold adm-int-secret-input" value="<?= e((string) $newMonitoringToken) ?>" readonly>
                <button type="button" class="btn btn-secondary" data-copy-target="new_token_field">
                    <?= svg_icon('copy') ?> Kopieren
                </button>
            </div>
            <small class="form-hint text-muted adm-int-secret-hint">
                Header: <code class="adm-int-code-chip text-mono">X-API-Key: <?= e((string) $newMonitoringToken) ?></code> oder <code class="adm-int-code-chip text-mono">Authorization: Bearer <?= e((string) $newMonitoringToken) ?></code>
            </small>
        </div>
    <?php endif; ?>

    <div class="adm-wh-tabs mb-lg" role="tablist">
        <button type="button"
                class="adm-wh-tab-btn<?= $activeTab === 'sub-tab' ? ' active' : '' ?>"
                role="tab"
                data-wh-tab="sub-tab"
                aria-selected="<?= $activeTab === 'sub-tab' ? 'true' : 'false' ?>">
            <?= svg_icon('send') ?> Ausgehend (<?= (int) count($subscriptions) ?>)
        </button>
        <button type="button"
                class="adm-wh-tab-btn"
                role="tab"
                data-wh-tab="token-tab"
                aria-selected="false">
            <?= svg_icon('key') ?> Eingehend / Monitoring (<?= (int) count($tokens) ?>)
        </button>
        <button type="button"
                class="adm-wh-tab-btn<?= $activeTab === 'queue-tab' ? ' active' : '' ?>"
                role="tab"
                data-wh-tab="queue-tab"
                aria-selected="<?= $activeTab === 'queue-tab' ? 'true' : 'false' ?>">
            <?= svg_icon('list') ?> Warteschlange (<?= (int) count($queueItems) ?>)
        </button>
    </div>

    <!-- Tab 1: Ausgehende Webhook-Abonnements -->
    <div id="sub-tab" class="adm-wh-tab-pane<?= $activeTab === 'sub-tab' ? '' : ' d-none' ?>">
        <div class="card mb-lg">
            <div class="card-header flex-between">
                <h3>Abonnements</h3>
                <div class="action-group">
                    <span class="badge badge-neutral"><?= (int) count($subscriptions) ?></span>
                    <?php if ($canManage): ?>
                        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-webhook">
                            <?= svg_icon('plus') ?> Neuer Webhook
                        </button>
                    <?php endif; ?>
                </div>
            </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Format</th>
                                    <th>Ereignisse</th>
                                    <th>Service-Center</th>
                                    <th>Status</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($subscriptions)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">
                                            Keine Webhooks konfiguriert.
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
                                                    <span class="badge badge-success" title="HMAC-Signatur aktiv">Signiert</span>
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
                                                <?= e($sub->serviceCenterName ?? 'Alle Center') ?>
                                            </td>
                                            <td>
                                                <?php if ($sub->isActive): ?>
                                                    <span class="badge badge-success">Aktiv</span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral">Inaktiv</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right">
                                                <?php if ($canManage): ?>
                                                    <div class="action-group">
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/test" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm" title="Testaufruf absenden">
                                                                Test
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm">
                                                                <?= $sub->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/<?= (int) $sub->id ?>/delete" class="inline-form" data-confirm="Möchtest du dieses Webhook-Abonnement wirklich löschen?" data-confirm-title="Webhook-Abonnement löschen">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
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
        </div>
    </div>

    <!-- Tab 2: Eingehende Monitoring-Trigger & REST-Tokens -->
    <div id="token-tab" class="adm-wh-tab-pane d-none">
        <div class="form-stack mb-lg">
            <div class="card">
                <div class="card-header flex-between">
                    <h3>Monitoring-Tokens</h3>
                    <div class="action-group">
                        <span class="badge badge-neutral"><?= (int) count($tokens) ?></span>
                        <?php if ($canManage): ?>
                            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-monitoring-token">
                                <?= svg_icon('plus') ?> Neuer Monitoring-Token
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>System</th>
                                    <th>Token-Hash</th>
                                    <th>Service-Center</th>
                                    <th>Zuletzt genutzt</th>
                                    <th>Status</th>
                                    <th class="text-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($tokens)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">
                                            Keine Monitoring-Tokens vorhanden.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($tokens as $tok): ?>
                                        <tr>
                                            <td><strong><?= e($tok->name) ?></strong></td>
                                            <td>
                                                <code class="adm-int-code-chip text-mono"><?= e(substr($tok->tokenHash, 0, 12)) ?>...</code>
                                            </td>
                                            <td><?= e($tok->serviceCenterName ?? 'Standard (IT)') ?></td>
                                            <td class="text-mono">
                                                <?= $tok->lastUsedAt ? e(\App\Core\View::formatLocal($tok->lastUsedAt, 'd.m.Y H:i')) : '<span class="text-muted">Nie</span>' ?>
                                            </td>
                                            <td>
                                                <?php if ($tok->isActive): ?>
                                                    <span class="badge badge-success">Aktiv</span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral">Inaktiv</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right">
                                                <?php if ($canManage): ?>
                                                    <div class="action-group">
                                                        <form method="post" action="/admin/webhooks/tokens/<?= (int) $tok->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-sm">
                                                                <?= $tok->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/webhooks/tokens/<?= (int) $tok->id ?>/delete" class="inline-form" data-confirm="Möchtest du diesen Monitoring-Token wirklich löschen?" data-confirm-title="Monitoring-Token löschen">
                                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm">Löschen</button>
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
            </div>

            <div class="card">
                <div class="card-header">
                    <h3>Schnittstelle (REST API)</h3>
                </div>
                <div class="card-body">
                    <p class="mt-0 text-muted adm-int-subtext">
                        HTTP-POST an den Monitoring-Endpunkt zur automatischen Ticketerstellung:
                    </p>
                    <pre class="adm-wh-code-block text-mono">POST /api/v1/inbound/monitoring-alert
Headers: X-API-Key: &lt;TOKEN&gt; | Content-Type: application/json</pre>
                    <strong class="adm-int-subtext">Beispiel (JSON):</strong>
                    <pre class="adm-wh-code-block text-mono">{
  "alert_id": "ZBX-102934",
  "title": "CPU-Auslastung &gt; 95%",
  "description": "Server SRV-DB-01 meldet 98% CPU-Last seit 5 Minuten.",
  "severity": "critical",
  "host": "srv-db-01",
  "status": "problem"
}</pre>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 3: Webhook-Warteschlange & Protokoll -->
    <div id="queue-tab" class="adm-wh-tab-pane<?= $activeTab === 'queue-tab' ? '' : ' d-none' ?>">
        <div class="card">
            <div class="card-header flex-between">
                <h3>Warteschlange</h3>
                <div class="action-group">
                    <a href="/admin/webhooks?queue_status=" class="btn btn-sm <?= $queueFilter === '' ? 'btn-secondary' : 'btn-outline' ?>">Alle</a>
                    <a href="/admin/webhooks?queue_status=queued" class="btn btn-sm <?= $queueFilter === 'queued' ? 'btn-secondary' : 'btn-outline' ?>">Wartend</a>
                    <a href="/admin/webhooks?queue_status=failed" class="btn btn-sm <?= $queueFilter === 'failed' ? 'btn-secondary' : 'btn-outline' ?>">Fehlgeschlagen</a>
                    <a href="/admin/webhooks?queue_status=success" class="btn btn-sm <?= $queueFilter === 'success' ? 'btn-secondary' : 'btn-outline' ?>">Erfolgreich</a>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Ereignis &amp; Ziel</th>
                                <th>Status</th>
                                <th>Versuche</th>
                                <th>HTTP-Code</th>
                                <th>Zeitpunkt</th>
                                <th>Meldung</th>
                                <th class="text-right">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($queueItems)): ?>
                                <tr>
                                    <td colspan="8" class="empty-cell">
                                        Die Warteschlange ist leer.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($queueItems as $q): ?>
                                    <tr>
                                        <td class="text-mono">#<?= (int) $q->id ?></td>
                                        <td>
                                            <strong><?= e($q->eventName) ?></strong>
                                            <div class="text-muted text-mono adm-int-subtext">
                                                <?= e($q->subscriptionName ?? 'Abonnement #' . $q->subscriptionId) ?>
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
                                            <div><span class="text-muted">Geplant:</span> <?= e(\App\Core\View::formatLocal($q->scheduledAt, 'd.m. H:i:s')) ?></div>
                                            <?php if ($q->deliveredAt): ?>
                                                <div><span class="text-success">Zugestellt:</span> <?= e(\App\Core\View::formatLocal($q->deliveredAt, 'd.m. H:i:s')) ?></div>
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
                                                    <button type="submit" class="btn btn-secondary btn-sm">Wiederholen</button>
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
        </div>
    </div>

    <?php if ($canManage): ?>
        <!-- Modal: Neuer Webhook -->
        <div id="modal-create-webhook" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createWebhookModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="createWebhookModalTitle" class="mt-0 mb-0">Neuer Webhook</h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-webhook" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/webhooks" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="sub_name">Name *</label>
                        <input type="text" id="sub_name" name="name" class="form-control" placeholder="z. B. Teams IT-Notfallrunde P1" required>
                    </div>

                    <div class="form-group mb-0">
                        <label for="sub_url">Ziel-URL *</label>
                        <input type="url" id="sub_url" name="target_url" class="form-control text-mono" placeholder="https://outlook.office.com/webhook/..." required>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="payload_format">Format *</label>
                            <select id="payload_format" name="payload_format" class="form-control">
                                <option value="ms_teams">Microsoft Teams</option>
                                <option value="slack">Slack / Mattermost</option>
                                <option value="generic_json" selected>JSON</option>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="filter_center">Service-Center (optional)</label>
                            <select id="filter_center" name="filter_service_center_id" class="form-control">
                                <option value="">Alle Service-Center</option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="secret_token">Geheimer Schlüssel (HMAC, optional)</label>
                        <input type="text" id="secret_token" name="secret_token" class="form-control text-mono" placeholder="Optionales Secret für X-ServiceAnker-Signature">
                    </div>

                    <div class="form-group mb-0">
                        <label>Ereignisse</label>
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
                                <input type="checkbox" name="subscribed_events[]" value="sla.breached" checked>
                                <span>sla.breached</span>
                            </label>
                            <label class="radio-inline-label text-mono">
                                <input type="checkbox" name="subscribed_events[]" value="approval.requested">
                                <span>approval.requested</span>
                            </label>
                            <label class="radio-inline-label">
                                <input type="checkbox" name="subscribed_events[]" value="*">
                                <span>Alle Ereignisse (*)</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-webhook">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">Webhook speichern</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Neuer Monitoring-Token -->
        <div id="modal-create-monitoring-token" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createMonitoringTokenModalTitle">
            <div class="app-modal-dialog">
                <div class="flex-between mb-lg">
                    <h3 id="createMonitoringTokenModalTitle" class="mt-0 mb-0">Neuer Monitoring-Token</h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-monitoring-token" aria-label="Schließen"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/webhooks/tokens" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-0">
                        <label for="tok_name">System *</label>
                        <input type="text" id="tok_name" name="name" class="form-control" placeholder="z. B. Zabbix Prod, Checkmk Cluster" required>
                    </div>

                    <div class="form-group mb-0">
                        <label for="tok_center">Service-Center</label>
                        <select id="tok_center" name="default_service_center_id" class="form-control">
                            <option value="">Standard (Center 1)</option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-monitoring-token">Abbrechen</button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('key') ?> Token erstellen
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
