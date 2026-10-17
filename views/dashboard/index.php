<?php
/**
 * @var int $activeUserCount
 * @var int $auditLogCount
 * @var list<\App\Models\AuditLog> $recentAuditLogs
 */
$user        = (array) \App\Core\Session::get('user', []);
$permissions = (array) \App\Core\Session::get('permissions', []);
?>
<div class="grid-stats">
    <div class="card stat-card">
        <div class="stat-label">Eingeloggte Rolle (RBAC)</div>
        <div class="stat-value"><?= e($user['role_label'] ?? 'Unbekannt') ?></div>
        <div class="stat-meta">Abteilung: <?= e($user['department'] ?? '–') ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Aktive Systembenutzer</div>
        <div class="stat-value"><?= e($activeUserCount) ?></div>
        <div class="stat-meta">6 ITIL-Standardrollen aktiv</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Revisionssichere Audit-Einträge</div>
        <div class="stat-value"><?= e($auditLogCount) ?></div>
        <div class="stat-meta">Append-Only Historie (UTC)</div>
    </div>
</div>

<div class="grid-two-col">
    <section class="card">
        <div class="card-header">
            <h2>Aktive Berechtigungen Ihrer Rolle</h2>
        </div>
        <div class="badge-list">
            <?php foreach ($permissions as $perm): ?>
                <span class="badge badge-permission"><?= e($perm) ?></span>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Systemstatus (Meilenstein 1)</h2>
        </div>
        <ul class="check-list">
            <li>✅ MySQL 8.0 Schema (3NF) &amp; Append-Only Audit-Log aktiv</li>
            <li>✅ Session-Hardening, CSRF-Schutz &amp; Brute-Force-Lockout aktiv</li>
            <li>✅ Rollenbasierte Zugriffskontrolle (RBAC) &amp; Revisor-Schreibschutz aktiv</li>
            <li>✅ Deterministische UTC-Zeitstempel via <code>ClockInterface</code> aktiv</li>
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
