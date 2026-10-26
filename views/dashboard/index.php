<?php
/**
 * @var int $activeUserCount
 * @var int $auditLogCount
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $ticketStats
 * @var list<\App\Models\AuditLog> $recentAuditLogs
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 * @var array{active_entitlements: int, assigned_positions: int} $irmStats
 */
$user          = (array) \App\Core\Session::get('user', []);
$permissions   = (array) \App\Core\Session::get('permissions', []);
$stats         = $ticketStats ?? ['total' => 0, 'open_incidents' => 0, 'open_requests' => 0, 'pending' => 0];
$activeBanners = $activeBanners ?? [];
$irmStats      = $irmStats ?? ['active_entitlements' => 0, 'assigned_positions' => 0];
?>

<?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

<?php 
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$canUseDeflection = \App\Core\Session::hasPermission('deflection.use') || $roleSlug === 'requester';
?>
<?php if ($canUseDeflection && is_dashboard_widget_visible('smart_search')): ?>
<section class="card smart-search-card mb-lg" style="background:linear-gradient(135deg, #1e293b 0%, #0f172a 100%);color:#fff;padding:2rem 2.5rem;border-radius:12px;box-shadow:0 10px 25px -5px rgba(0,0,0,0.1),0 8px 10px -6px rgba(0,0,0,0.1);">
    <div style="max-width:760px;margin:0 auto;text-align:center;">
        <h1 style="font-size:1.75rem;font-weight:700;margin-bottom:0.5rem;color:#f8fafc;">
            Wie können wir Ihnen heute helfen?
        </h1>
        <p style="color:#94a3b8;font-size:1rem;margin-bottom:1.5rem;">
            Geben Sie Ihr Anliegen ein, um passende Lösungen oder Anträge zu finden.
        </p>

        <div class="smart-search-wrapper" style="position:relative;text-align:left;">
            <div style="position:relative;display:flex;align-items:center;">
                <span style="position:absolute;left:1.1rem;display:inline-flex;align-items:center;color:#64748b;pointer-events:none;"><?= svg_icon('search', ['style' => 'width:1.25rem;height:1.25rem;']) ?></span>
                <input type="text" id="smart-search-input" class="form-control" autocomplete="off"
                       placeholder="z.B. Drucker druckt nicht, VPN verbindet nicht..."
                       style="width:100%;padding:1rem 1rem 1rem 3.2rem;font-size:1.05rem;border-radius:10px;border:2px solid #334155;background:#0f172a;color:#f8fafc;outline:none;box-shadow:0 4px 6px -1px rgba(0,0,0,0.2);">
                <span id="smart-search-spinner" style="display:none;position:absolute;right:1.1rem;align-items:center;color:#64748b;"><?= svg_icon('spinner', ['class' => 'icon icon-spin', 'style' => 'width:1.25rem;height:1.25rem;']) ?></span>
            </div>

            <!-- Dropdown Container für Live-Vorschläge -->
            <div id="smart-search-dropdown" class="card" style="display:none;position:absolute;top:calc(100% + 8px);left:0;right:0;z-index:999;background:#ffffff;color:#1e293b;border-radius:10px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.2),0 8px 10px -6px rgba(0,0,0,0.2);max-height:520px;overflow-y:auto;border:1px solid #cbd5e1;">
            </div>
        </div>
        
        <!-- Schnelleinstiegs-Kategorien -->
        <div style="margin-top:1.25rem;display:flex;justify-content:center;gap:0.75rem;flex-wrap:wrap;font-size:0.88rem;">
            <span style="color:#94a3b8;align-self:center;">Häufige Themen:</span>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Passwort zurücksetzen" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">Passwort zurücksetzen</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="VPN Verbindung" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">VPN-Zugang</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Hardware bestellen" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">Hardware anfordern</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Drucker einrichten" style="color:#e2e8f0;border-color:#475569;background:rgba(255,255,255,0.05);">Drucker</button>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (is_dashboard_widget_visible('action_tiles') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
<section class="portal-dispatcher mb-lg">
    <div class="portal-section-header">
        <h2><?= is_module_enabled('ticketing') ? 'Art des Problems' : 'Aktionen &amp; Anträge' ?></h2>
    </div>

    <div class="grid-action-tiles">
        <?php if (is_module_enabled('ticketing') && \App\Core\Session::hasPermission('ticket.create')): ?>
            <a href="/tickets/create-incident" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('settings') ?>
                </span>
                <h3>Störung melden</h3>
                <p>Etwas funktioniert nicht, ist ausgefallen oder ein technischer Fehler liegt vor.</p>
            </a>

            <a href="/tickets/create-request" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('help-circle') ?>
                </span>
                <h3>Anfrage oder Hilfe</h3>
                <p>Neue Hard- oder Software, Zugriffsrechte anfragen oder allgemeine Auskunft einholen.</p>
            </a>
        <?php elseif (is_module_enabled('irm')): ?>
            <a href="/irm/request" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('shield') ?>
                </span>
                <h3>Berechtigung anfordern</h3>
                <p>Neue Systemrollen, Zugriffsrechte oder Berechtigungen im IRM-Katalog anfragen.</p>
            </a>

            <a href="/orders" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('file-text') ?>
                </span>
                <h3>Meine Aufträge</h3>
                <p>Status aller eigenen Anträge, Berechtigungsanfragen und Prüfprozesse einsehen.</p>
            </a>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<div class="grid-stats">
    <?php if (is_dashboard_widget_visible('ticket_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label">Offene Störungen</div>
            <div class="stat-value"><?= e($stats['open_incidents']) ?></div>
            <div class="stat-meta"><a href="/tickets?type=incident">Störungen anzeigen &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Offene Anfragen</div>
            <div class="stat-value"><?= e($stats['open_requests']) ?></div>
            <div class="stat-meta"><a href="/tickets?type=service_request">Anfragen anzeigen &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Frist pausiert</div>
            <div class="stat-value"><?= e($stats['pending']) ?></div>
            <div class="stat-meta">Warten auf Rückmeldung</div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('irm_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label">Aktive Berechtigungen</div>
            <div class="stat-value"><?= e((string)($irmStats['active_entitlements'] ?? 0)) ?></div>
            <div class="stat-meta"><a href="/irm/my-access">Meine Berechtigungen &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Zugewiesene Stellen</div>
            <div class="stat-value"><?= e((string)($irmStats['assigned_positions'] ?? 0)) ?></div>
            <div class="stat-meta"><a href="/irm/positions">Stellen anzeigen &rarr;</a></div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('audit_logs')): ?>
        <div class="card stat-card">
            <div class="stat-label">Protokolleinträge</div>
            <div class="stat-value"><?= e($auditLogCount) ?></div>
            <div class="stat-meta"><?= e($activeUserCount) ?> aktive Benutzer</div>
        </div>
    <?php endif; ?>
</div>

<div class="grid-two-col">
    <section class="card">
        <div class="card-header">
            <h2>Ihre Berechtigungen</h2>
        </div>
        <div class="badge-list">
            <?php foreach ($permissions as $perm): ?>
                <span class="badge badge-permission"><?= e($perm) ?></span>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Systemfunktionen</h2>
        </div>
        <ul class="check-list" style="list-style:none;padding-left:0;">
            <li style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.35rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Störungen und Serviceanfragen</li>
            <li style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.35rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Rollenbasierte Statuswechsel mit Pflichtfeldern</li>
            <li style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.35rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Automatische Prioritäts- und Fristenberechnung</li>
            <li style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.35rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Fristenüberwachung nach Arbeitszeiten und Feiertagen</li>
            <li style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.35rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Automatische Zuweisung und Teilaufgaben</li>
            <li style="display:flex;align-items:center;gap:0.4rem;"><?= svg_icon('check', ['class' => 'icon text-success']) ?> E-Mail-Empfang und -Versand</li>
        </ul>
    </section>
</div>

<?php if ($recentAuditLogs !== [] && is_dashboard_widget_visible('audit_logs')): ?>
<section class="card mt-lg">
    <div class="card-header flex-between">
        <h2>Letzte Protokolleinträge</h2>
        <a href="/audit" class="btn btn-outline btn-sm">Alle anzeigen &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Akteur</th>
                    <th>Objekt</th>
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
                        <td class="text-mono">
                            <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                <?= e($log->ipAddress ?? '–') ?>
                            <?php else: ?>
                                <span class="text-muted small"><em>Verborgen</em></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
