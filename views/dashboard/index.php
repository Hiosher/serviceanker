<?php
/**
 * @var int $activeUserCount
 * @var int $auditLogCount
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $ticketStats
 * @var list<\App\Models\AuditLog> $recentAuditLogs
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 */
$user        = (array) \App\Core\Session::get('user', []);
$permissions = (array) \App\Core\Session::get('permissions', []);
$stats       = $ticketStats ?? ['total' => 0, 'open_incidents' => 0, 'open_requests' => 0, 'pending' => 0];
$activeBanners = $activeBanners ?? [];
?>

<?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

<div class="grid-stats">
    <div class="card stat-card">
        <div class="stat-label">Offene Incidents (Störungen)</div>
        <div class="stat-value"><?= e($stats['open_incidents']) ?></div>
        <div class="stat-meta"><a href="/tickets?type=incident">Zur Incident-Queue &rarr;</a></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Offene Service Requests</div>
        <div class="stat-value"><?= e($stats['open_requests']) ?></div>
        <div class="stat-meta"><a href="/tickets?type=service_request">Zu den Service-Anfragen &rarr;</a></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">SLA-Pausiert (Pending States)</div>
        <div class="stat-value"><?= e($stats['pending']) ?></div>
        <div class="stat-meta">Warten auf Kunde / Drittanbieter</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Revisionssichere Audit-Einträge</div>
        <div class="stat-value"><?= e($auditLogCount) ?></div>
        <div class="stat-meta">Append-Only Historie (UTC) &bull; <?= e($activeUserCount) ?> Benutzer</div>
    </div>
</div>

<?php if (\App\Core\Session::hasPermission('ticket.create') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
<section class="card mb-lg">
    <div class="flex-between">
        <div>
            <h2 style="margin:0;font-size:1.05rem;">Schnellaktionen: ITIL-Prozesstrennung</h2>
            <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.88rem;">
                Wählen Sie den passenden ITIL-v4-Prozess für Ihr Anliegen:
            </p>
        </div>
        <div class="filter-actions">
            <a href="/tickets/create-incident" class="btn btn-primary">🚨 Störung melden (Incident)</a>
            <a href="/tickets/create-request" class="btn btn-outline">🛒 Service Request aus Katalog bestellen</a>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="grid-two-col">
    <section class="card">
        <div class="card-header">
            <h2>Aktive Berechtigungen Ihrer Rolle (<?= e($user['role_label'] ?? 'Unbekannt') ?>)</h2>
        </div>
        <div class="badge-list">
            <?php foreach ($permissions as $perm): ?>
                <span class="badge badge-permission"><?= e($perm) ?></span>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Systemstatus (Meilenstein 1 bis 3)</h2>
        </div>
        <ul class="check-list">
            <li>✅ Strikte Trennung Incident vs. Service Request inkl. JSON-Schema-Validierung</li>
            <li>✅ Rollenbasierte ITIL State Machine mit Pflichtfeldprüfung (Lösungstext)</li>
            <li>✅ Prioritätsmatrix (Impact &times; Urgency) &amp; automatische SLA-Profil-Zuweisung</li>
            <li>✅ Netto-SLA-Engine mit Geschäftszeiten, Feiertagskalender &amp; Stop-Watch-Pausen</li>
            <li>✅ Event-Dispatcher für Auto-Routing, parallele Sub-Tasks &amp; Child-Ticket-Vererbung</li>
            <li>✅ IMAP-E-Mail-Ingest (mit Loop-Protection) &amp; asynchrone SMTP-Versand-Queue</li>
        </ul>
    </section>
</div>

<?php if ($recentAuditLogs !== []): ?>
<section class="card mt-lg">
    <div class="card-header flex-between">
        <h2>Letzte Sicherheits- &amp; Systemereignisse (Audit-Trail)</h2>
        <a href="/audit" class="btn btn-outline btn-sm">Vollständigen Audit-Trail öffnen &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Zeitpunkt (Lokal)</th>
                    <th>Akteur</th>
                    <th>Entität</th>
                    <th>Aktion</th>
                    <th>IP-Adresse</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentAuditLogs as $log): ?>
                    <tr>
                        <td class="text-mono"><?= e(\App\Core\View::formatLocal($log->createdAt, 'd.m.Y H:i:s')) ?></td>
                        <td><?= e($log->actorUsername ?? 'System / CLI') ?></td>
                        <td><span class="badge"><?= e($log->entityType) ?> #<?= e($log->entityId) ?></span></td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td class="text-mono"><?= e($log->ipAddress ?? '–') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
