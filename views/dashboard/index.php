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

<?php 
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$canUseDeflection = \App\Core\Session::hasPermission('deflection.use') || $roleSlug === 'requester';
?>
<?php if ($canUseDeflection): ?>
<section class="card smart-search-card mb-lg" style="background:linear-gradient(135deg, #1e293b 0%, #0f172a 100%);color:#fff;padding:2rem 2.5rem;border-radius:12px;box-shadow:0 10px 25px -5px rgba(0,0,0,0.1),0 8px 10px -6px rgba(0,0,0,0.1);">
    <div style="max-width:760px;margin:0 auto;text-align:center;">
        <h1 style="font-size:1.75rem;font-weight:700;margin-bottom:0.5rem;color:#f8fafc;">
            Wie können wir Ihnen heute helfen?
        </h1>
        <p style="color:#94a3b8;font-size:1rem;margin-bottom:1.5rem;">
            Geben Sie Ihr Anliegen in natürlicher Sprache ein. Wir schlagen Ihnen sofort passende Lösungsanleitungen oder Antragsformulare vor.
        </p>

        <div class="smart-search-wrapper" style="position:relative;text-align:left;">
            <div style="position:relative;display:flex;align-items:center;">
                <span style="position:absolute;left:1.1rem;font-size:1.25rem;color:#64748b;pointer-events:none;">🔍</span>
                <input type="text" id="smart-search-input" class="form-control" autocomplete="off"
                       placeholder="z.B. Drucker druckt Streifen, VPN verbindet nicht, Headset bestellen..."
                       style="width:100%;padding:1rem 1rem 1rem 3.2rem;font-size:1.05rem;border-radius:10px;border:2px solid #334155;background:#0f172a;color:#f8fafc;outline:none;box-shadow:0 4px 6px -1px rgba(0,0,0,0.2);">
                <span id="smart-search-spinner" style="display:none;position:absolute;right:1.1rem;font-size:1.1rem;">⏳</span>
            </div>

            <!-- Dropdown Container für Live-Vorschläge -->
            <div id="smart-search-dropdown" class="card" style="display:none;position:absolute;top:calc(100% + 8px);left:0;right:0;z-index:999;background:#ffffff;color:#1e293b;border-radius:10px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.2),0 8px 10px -6px rgba(0,0,0,0.2);max-height:520px;overflow-y:auto;border:1px solid #cbd5e1;">
            </div>
        </div>
        
        <!-- Schnelleinstiegs-Kategorien -->
        <div style="margin-top:1.25rem;display:flex;justify-content:center;gap:0.75rem;flex-wrap:wrap;font-size:0.88rem;">
            <span style="color:#94a3b8;align-self:center;">Häufige Themen:</span>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Passwort zurücksetzen" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">🔑 Passwort-Reset</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="VPN Verbindung" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">🌐 VPN-Zugang</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Hardware bestellen" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">🛒 Hardware-Bestellung</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Drucker einrichten" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">🖨️ Drucker</button>
        </div>
    </div>
</section>
<?php endif; ?>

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
