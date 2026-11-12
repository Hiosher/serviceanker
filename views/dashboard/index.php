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
<section class="card smart-search-card mb-lg">
    <div class="smart-search-inner">
        <h2 class="smart-search-title">
            Wie können wir dir heute helfen?
        </h2>
        <p class="smart-search-subtitle">
            Gib dein Anliegen ein, um passende Lösungen oder Anträge zu finden.
        </p>

        <div class="smart-search-wrapper">
            <div class="smart-search-field-row">
                <span class="smart-search-icon-left"><?= svg_icon('search') ?></span>
                <input type="text" id="smart-search-input" class="form-control smart-search-input-hero" autocomplete="off"
                       placeholder="z. B. Drucker druckt nicht, VPN verbindet nicht...">
                <span id="smart-search-spinner" class="smart-search-spinner-right"><?= svg_icon('spinner', ['class' => 'icon icon-spin']) ?></span>
            </div>

            <!-- Dropdown Container für Live-Vorschläge -->
            <div id="smart-search-dropdown" class="card smart-search-dropdown-card">
            </div>
        </div>
        
        <!-- Schnelleinstiegs-Kategorien -->
        <div class="smart-search-topics">
            <span class="smart-search-topics-label">Häufige Themen:</span>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Passwort zurücksetzen">Passwort zurücksetzen</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="VPN Verbindung">VPN-Zugang</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Hardware bestellen">Hardware anfordern</button>
            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="Drucker einrichten">Drucker</button>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (is_dashboard_widget_visible('action_tiles')): ?>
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

            <?php if (is_module_enabled(\App\Enums\SystemModule::SELF_SERVICE_ORDERS)): ?>
            <a href="/orders" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('file-text') ?>
                </span>
                <h3>Meine Aufträge</h3>
                <p>Status aller eigenen Anträge, Berechtigungsanfragen und Prüfprozesse einsehen.</p>
            </a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if (is_dashboard_widget_visible('navigation_tiles')): ?>
    <?php require __DIR__ . '/partials/navigation_tiles.php'; ?>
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

<?php if ($recentAuditLogs !== [] && is_dashboard_widget_visible('audit_logs')): ?>
<section class="card mt-lg">
    <div class="card-header flex-between">
        <h2>Letzte Protokolleinträge</h2>
        <a href="/audit" class="btn btn-outline btn-sm">Alle anzeigen &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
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
                        <td><span class="badge badge-neutral"><?= e($log->entityType) ?> #<?= e($log->entityId) ?></span></td>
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
