<?php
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
$csrfToken = (string) Session::get('csrf_token', '');
?>

<div class="mb-4 flex-between">
    <div>
        <h2>Webhook- &amp; Event-Automation</h2>
        <p class="text-muted">
            Asynchrone Benachrichtigungen an ChatOps (Microsoft Teams, Slack) und REST-Endpunkte bei Vorfällen sowie Inbound-Monitoring-Trigger (F-011).
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="/admin/webhooks" class="btn btn-outline btn-sm">🔄 Aktualisieren</a>
    </div>
</div>

<?php if ($newMonitoringToken): ?>
    <div class="alert alert-warning mb-4" style="border-left: 5px solid #f59e0b; background: #fffbeb; padding: 1.25rem;">
        <h4 style="color: #b45309; margin-top:0;">⚠️ Neuer Monitoring-API-Token generiert!</h4>
        <p class="mb-2">
            Kopieren Sie diesen Token <strong>jetzt</strong>. Er wird aus Sicherheitsgründen im Klartext niemals wieder angezeigt!
        </p>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="new_token_field" class="form-control font-monospace" style="font-weight:700; background:#ffffff; color:#0f172a;" value="<?= e($newMonitoringToken) ?>" readonly>
            <button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('new_token_field').value); alert('Monitoring-Token in die Zwischenablage kopiert!');">
                📋 Kopieren
            </button>
        </div>
        <small class="text-muted mt-2 d-block">
            Header für Zabbix, Checkmk oder Prometheus: <code>X-API-Key: <?= e($newMonitoringToken) ?></code> oder <code>Authorization: Bearer <?= e($newMonitoringToken) ?></code>
        </small>
    </div>
<?php endif; ?>

<!-- Tabs Navigation -->
<div class="tabs-nav mb-4" style="display: flex; gap: 0.5rem; border-bottom: 2px solid #e2e8f0; padding-bottom: 0.5rem;">
    <button type="button" class="btn btn-sm btn-primary tab-btn" onclick="switchTab('sub-tab', this)">
        📢 Outbound Webhooks (<?= count($subscriptions) ?>)
    </button>
    <button type="button" class="btn btn-sm btn-outline tab-btn" onclick="switchTab('token-tab', this)">
        🛡️ Inbound Monitoring Trigger (<?= count($tokens) ?>)
    </button>
    <button type="button" class="btn btn-sm btn-outline tab-btn" onclick="switchTab('queue-tab', this)">
        ⏳ Webhook-Queue &amp; Logs (<?= count($queueItems) ?>)
    </button>
</div>

<!-- ========================================================================= -->
<!-- Tab 1: Outbound Webhook Subscriptions -->
<!-- ========================================================================= -->
<div id="sub-tab" class="tab-pane active">
    <div class="grid-two-col mb-4">
        <!-- Liste der Abonnements -->
        <div class="card">
            <div class="card-header flex-between">
                <h3>Konfigurierte Webhook-Abonnements</h3>
                <span class="badge bg-secondary"><?= count($subscriptions) ?> aktiv/inaktiv</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($subscriptions)): ?>
                    <div class="p-4 text-center text-muted">
                        Noch keine Webhook-Abonnements angelegt. Richten Sie ein neues Abonnement für Teams, Slack oder HTTP-Webhooks ein.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Format</th>
                                    <th>Events</th>
                                    <th>Service-Center</th>
                                    <th>Status</th>
                                    <th class="text-end">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subscriptions as $sub): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($sub->name) ?></strong>
                                            <div class="text-muted font-monospace" style="font-size: 0.75rem; word-break: break-all;">
                                                <?= e($sub->httpMethod) ?> <?= e($sub->targetUrl) ?>
                                            </div>
                                            <?php if ($sub->secretToken): ?>
                                                <small class="text-success" title="HMAC-SHA256 Signatur aktiv">🔒 HMAC aktiv</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?= e($sub->payloadFormat->label()) ?></span>
                                        </td>
                                        <td>
                                            <?php foreach ($sub->subscribedEvents as $ev): ?>
                                                <span class="badge bg-secondary" style="font-size:0.75rem;"><?= e($ev) ?></span>
                                            <?php endforeach; ?>
                                        </td>
                                        <td>
                                            <?= e($sub->serviceCenterName ?? 'Alle Center') ?>
                                        </td>
                                        <td>
                                            <?php if ($sub->isActive): ?>
                                                <span class="badge bg-success">Aktiv</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inaktiv</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($canManage): ?>
                                                <form method="post" action="/admin/webhooks/<?= e($sub->id) ?>/test" class="d-inline">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline" title="Testaufruf sofort absenden">
                                                        ⚡ Test
                                                    </button>
                                                </form>
                                                <form method="post" action="/admin/webhooks/<?= e($sub->id) ?>/toggle" class="d-inline">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline">
                                                        <?= $sub->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                    </button>
                                                </form>
                                                <form method="post" action="/admin/webhooks/<?= e($sub->id) ?>/delete" class="d-inline" onsubmit="return confirm('Möchten Sie dieses Webhook-Abonnement wirklich löschen?');">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Formular: Neues Webhook-Abonnement anlegen -->
        <?php if ($canManage): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Neuen Webhook registrieren</h3>
                </div>
                <div class="card-body">
                    <form method="post" action="/admin/webhooks" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                        <div class="form-group mb-3">
                            <label for="sub_name">Abonnement-Name *</label>
                            <input type="text" id="sub_name" name="name" class="form-control" placeholder="z. B. Teams IT-Notfallrunde P1" required>
                        </div>

                        <div class="form-group mb-3">
                            <label for="sub_url">Ziel-URL (Webhook-Endpunkt) *</label>
                            <input type="url" id="sub_url" name="target_url" class="form-control font-monospace" placeholder="https://outlook.office.com/webhook/..." required>
                        </div>

                        <div class="form-group mb-3">
                            <label for="payload_format">Payload-Format *</label>
                            <select id="payload_format" name="payload_format" class="form-control">
                                <option value="ms_teams">Microsoft Teams (MessageCard / Adaptive Card)</option>
                                <option value="slack">Slack / Mattermost (Incoming Webhook)</option>
                                <option value="generic_json" selected>Generic JSON (Custom REST-API)</option>
                            </select>
                        </div>

                        <div class="form-group mb-3">
                            <label for="secret_token">Geheimes Token (HMAC-SHA256 Signatur) <small class="text-muted">(Optional)</small></label>
                            <input type="text" id="secret_token" name="secret_token" class="form-control font-monospace" placeholder="Optionales Secret für X-ServiceAnker-Signature">
                        </div>

                        <div class="form-group mb-3">
                            <label for="filter_center">Service-Center Filter <small class="text-muted">(Optional)</small></label>
                            <select id="filter_center" name="filter_service_center_id" class="form-control">
                                <option value="">Alle Service-Center</option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-3">
                            <label>Abonnierte Domain-Events</label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; margin-top: 0.25rem;">
                                <label><input type="checkbox" name="subscribed_events[]" value="ticket.created" checked> ticket.created</label>
                                <label><input type="checkbox" name="subscribed_events[]" value="ticket.status_changed" checked> ticket.status_changed</label>
                                <label><input type="checkbox" name="subscribed_events[]" value="ticket.transferred"> ticket.transferred</label>
                                <label><input type="checkbox" name="subscribed_events[]" value="sla.breached" checked> sla.breached</label>
                                <label><input type="checkbox" name="subscribed_events[]" value="approval.requested"> approval.requested</label>
                                <label><input type="checkbox" name="subscribed_events[]" value="*"> Alle Events (*)</label>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Webhook-Abonnement speichern</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ========================================================================= -->
<!-- Tab 2: Inbound Monitoring Trigger & REST Tokens -->
<!-- ========================================================================= -->
<div id="token-tab" class="tab-pane" style="display: none;">
    <div class="grid-two-col mb-4">
        <!-- Token Liste -->
        <div class="card">
            <div class="card-header flex-between">
                <h3>Monitoring-API-Tokens</h3>
                <span class="badge bg-secondary"><?= count($tokens) ?> Tokens</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($tokens)): ?>
                    <div class="p-4 text-center text-muted">
                        Noch keine Inbound-API-Tokens für Monitoring-Systeme eingerichtet.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th>System / Name</th>
                                    <th>Token Hash</th>
                                    <th>Standard-Center</th>
                                    <th>Letzte Nutzung</th>
                                    <th>Status</th>
                                    <th class="text-end">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tokens as $tok): ?>
                                    <tr>
                                        <td><strong><?= e($tok->name) ?></strong></td>
                                        <td>
                                            <code style="font-size: 0.8rem;"><?= e(substr($tok->tokenHash, 0, 12)) ?>...</code>
                                        </td>
                                        <td><?= e($tok->serviceCenterName ?? 'Standard (IT)') ?></td>
                                        <td>
                                            <?= $tok->lastUsedAt ? e($tok->lastUsedAt->format('d.m.Y H:i')) : '<span class="text-muted">Nie</span>' ?>
                                        </td>
                                        <td>
                                            <?php if ($tok->isActive): ?>
                                                <span class="badge bg-success">Aktiv</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Inaktiv</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($canManage): ?>
                                                <form method="post" action="/admin/webhooks/tokens/<?= e($tok->id) ?>/toggle" class="d-inline">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline">
                                                        <?= $tok->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                                    </button>
                                                </form>
                                                <form method="post" action="/admin/webhooks/tokens/<?= e($tok->id) ?>/delete" class="d-inline" onsubmit="return confirm('Monitoring-Token wirklich widerrufen?');">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Löschen</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Token erstellen & Dokumentation -->
        <div>
            <?php if ($canManage): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h3>Neuen Monitoring-Token erzeugen</h3>
                    </div>
                    <div class="card-body">
                        <form method="post" action="/admin/webhooks/tokens" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                            <div class="form-group mb-3">
                                <label for="tok_name">System-Name *</label>
                                <input type="text" id="tok_name" name="name" class="form-control" placeholder="z. B. Zabbix Prod, Checkmk Cluster" required>
                            </div>

                            <div class="form-group mb-3">
                                <label for="tok_center">Standard-Service-Center</label>
                                <select id="tok_center" name="default_service_center_id" class="form-control">
                                    <option value="">Standard (Center 1)</option>
                                    <?php foreach ($serviceCenters as $sc): ?>
                                        <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">Token generieren</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Integrationsanleitung -->
            <div class="card">
                <div class="card-header">
                    <h3>Inbound REST-Trigger Schnittstelle</h3>
                </div>
                <div class="card-body" style="font-size: 0.85rem;">
                    <p>
                        Senden Sie HTTP-POST-Aufrufe an den Monitoring-Endpunkt, um Incidents automatisch zu eröffnen, CIs zuzuordnen und wiederholte Alarme zu deduplizieren:
                    </p>
                    <div class="bg-light p-2 font-monospace mb-2" style="border-radius: 4px; overflow-x: auto;">
                        POST /api/v1/inbound/monitoring-alert<br>
                        Headers: X-API-Key: &lt;TOKEN&gt; | Content-Type: application/json
                    </div>
                    <strong>Beispiel-Payload (JSON):</strong>
                    <pre class="bg-light p-2 font-monospace mt-1" style="border-radius: 4px; overflow-x: auto;">{
  "alert_id": "ZBX-102934",
  "title": "CPU Auslastung &gt; 95%",
  "description": "Server SRV-DB-01 hat 98% CPU-Load seit 5 Minuten.",
  "severity": "critical",
  "host": "srv-db-01",
  "status": "problem"
}</pre>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- Tab 3: Webhook Queue & Logs -->
<!-- ========================================================================= -->
<div id="queue-tab" class="tab-pane" style="display: none;">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h3>Ausgehende Webhook-Warteschlange &amp; Protokoll</h3>
                <small class="text-muted">Abarbeitung erfolgt vollautomatisch im Hintergrund über <code>cli/cron_webhook_queue.php</code>.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="/admin/webhooks?queue_status=" class="btn btn-sm <?= $queueFilter === '' ? 'btn-primary' : 'btn-outline' ?>">Alle</a>
                <a href="/admin/webhooks?queue_status=queued" class="btn btn-sm <?= $queueFilter === 'queued' ? 'btn-primary' : 'btn-outline' ?>">Wartend</a>
                <a href="/admin/webhooks?queue_status=failed" class="btn btn-sm <?= $queueFilter === 'failed' ? 'btn-primary' : 'btn-outline' ?>">Fehlgeschlagen</a>
                <a href="/admin/webhooks?queue_status=success" class="btn btn-sm <?= $queueFilter === 'success' ? 'btn-primary' : 'btn-outline' ?>">Erfolgreich</a>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($queueItems)): ?>
                <div class="p-4 text-center text-muted">
                    Keine Einträge in der Webhook-Warteschlange gefunden.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Event &amp; Ziel</th>
                                <th>Status</th>
                                <th>Versuche</th>
                                <th>HTTP-Code</th>
                                <th>Geplant / Zugestellt</th>
                                <th>Fehler / Antwort</th>
                                <th class="text-end">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($queueItems as $q): ?>
                                <tr>
                                    <td>#<?= e($q->id) ?></td>
                                    <td>
                                        <strong><?= e($q->eventName) ?></strong>
                                        <div class="text-muted font-monospace" style="font-size:0.75rem;">
                                            <?= e($q->subscriptionName ?? 'Abo #' . $q->subscriptionId) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($q->status->badgeClass()) ?>">
                                            <?= e($q->status->label()) ?>
                                        </span>
                                    </td>
                                    <td><?= e($q->attempts) ?></td>
                                    <td>
                                        <?php if ($q->lastHttpCode): ?>
                                            <code><?= e($q->lastHttpCode) ?></code>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><small class="text-muted">Geplant:</small> <?= e($q->scheduledAt->format('d.m. H:i:s')) ?></div>
                                        <?php if ($q->deliveredAt): ?>
                                            <div><small class="text-success">Zugestellt:</small> <?= e($q->deliveredAt->format('d.m. H:i:s')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($q->lastError): ?>
                                            <span class="text-danger" style="font-size:0.8rem; display:inline-block; max-width:300px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= e($q->lastError) ?>">
                                                <?= e($q->lastError) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canManage && $q->status->value === 'failed'): ?>
                                            <form method="post" action="/admin/webhooks/queue/<?= e($q->id) ?>/retry" class="d-inline">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-sm btn-warning">🔄 Wiederholen</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function switchTab(tabId, btn) {
    document.querySelectorAll('.tab-pane').forEach(el => el.style.display = 'none');
    document.getElementById(tabId).style.display = 'block';

    document.querySelectorAll('.tab-btn').forEach(b => {
        b.classList.remove('btn-primary');
        b.classList.add('btn-outline');
    });

    btn.classList.remove('btn-outline');
    btn.classList.add('btn-primary');
}

// Falls Filter gesetzt war, direkt zum Queue-Tab springen
<?php if ($queueFilter !== ''): ?>
document.addEventListener('DOMContentLoaded', function() {
    const queueBtn = document.querySelectorAll('.tab-btn')[2];
    if (queueBtn) queueBtn.click();
});
<?php endif; ?>
</script>
