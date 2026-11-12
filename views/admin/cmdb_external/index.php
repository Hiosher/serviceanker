<?php
use App\Models\CmdbExternalConnector;

/**
 * @var list<CmdbExternalConnector> $connectors
 * @var int $pendingQueueCount
 * @var int $openConflictCount
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */

$canManage = \App\Core\Session::hasPermission('cmdb.external.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
$canSync = \App\Core\Session::hasPermission('cmdb.external.sync');
$canResolve = \App\Core\Session::hasPermission('cmdb.external.resolve_conflicts');
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Externe CMDB-Connectors & Föderierung (<?= count($connectors) ?>)</h2>
            <p class="text-muted" style="margin:0;font-size:0.9rem;">
                Bidirektionale Kopplung externer IT-Dokumentationssysteme (z. B. i-doit) via Shadow-Cache & Write-Back-Queue.
            </p>
        </div>
        <div class="actions" style="display:flex;gap:0.5rem;align-items:center;">
            <?php if ($canResolve && $openConflictCount > 0): ?>
                <a href="/admin/cmdb/external/conflicts" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:0.35rem;">
                    <?= svg_icon('alert-triangle') ?>
                    <span>Offene Konflikte (<?= $openConflictCount ?>)</span>
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a href="/admin/cmdb/external/create" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.35rem;">
                    <?= svg_icon('plus') ?> Neuer Connector
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- KPI / Statusleiste -->
    <div class="kpi-banner mb-lg" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:1.5rem;">
        <div class="card" style="padding:1rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:6px;">
            <div style="font-size:0.8rem;color:var(--text-muted,#64748b);font-weight:600;text-transform:uppercase;">Aktive Connectors</div>
            <div style="font-size:1.5rem;font-weight:700;margin-top:0.25rem;">
                <?= count(array_filter($connectors, fn($c) => $c->isActive)) ?> / <?= count($connectors) ?>
            </div>
        </div>
        <div class="card" style="padding:1rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:6px;">
            <div style="font-size:0.8rem;color:var(--text-muted,#64748b);font-weight:600;text-transform:uppercase;">Write-Back Warteschlange</div>
            <div style="font-size:1.5rem;font-weight:700;margin-top:0.25rem;color:<?= $pendingQueueCount > 0 ? 'var(--color-primary,#2563eb)' : 'inherit' ?>;">
                <?= $pendingQueueCount ?> ausstehend
            </div>
        </div>
        <div class="card" style="padding:1rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:6px;">
            <div style="font-size:0.8rem;color:var(--text-muted,#64748b);font-weight:600;text-transform:uppercase;">Synchronisationskonflikte</div>
            <div style="font-size:1.5rem;font-weight:700;margin-top:0.25rem;color:<?= $openConflictCount > 0 ? 'var(--color-danger,#dc2626)' : 'inherit' ?>;">
                <?= $openConflictCount ?> offen
            </div>
        </div>
    </div>

    <?php if (empty($connectors)): ?>
        <div class="empty-state text-center" style="padding:3rem 1rem;">
            <span class="text-muted"><?= svg_icon('server', ['style' => 'width:48px;height:48px;']) ?></span>
            <h3 style="margin-top:1rem;">Keine externen Inventar-Connectors (CMDB) eingerichtet</h3>
            <p class="text-muted">Binde bestehende Systeme wie i-doit an, um Inventarobjekte (CIs) synchron zu halten.</p>
            <?php if ($canManage): ?>
                <a href="/admin/cmdb/external/create" class="btn btn-primary btn-sm mt-md">Connector anlegen</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Name & System</th>
                        <th>API-Endpunkt</th>
                        <th>Modus</th>
                        <th>Intervall</th>
                        <th>Letzter Sync</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($connectors as $c): ?>
                        <tr>
                            <td>
                                <?php if ($c->isActive): ?>
                                    <span class="badge badge-success" style="background:#dcfce7;color:#166534;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;font-weight:600;">
                                        Aktiv
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-secondary" style="background:#f1f5f9;color:#64748b;padding:0.2rem 0.5rem;border-radius:4px;font-size:0.75rem;font-weight:600;">
                                        Pausiert
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($c->name) ?></strong>
                                <div style="font-size:0.8rem;color:var(--text-muted,#64748b);">
                                    <?= e($c->provider->label()) ?>
                                </div>
                            </td>
                            <td>
                                <code style="font-size:0.8rem;background:var(--bg-subtle,#f1f5f9);padding:0.15rem 0.35rem;border-radius:3px;">
                                    <?= e($c->apiUrl) ?>
                                </code>
                            </td>
                            <td>
                                <span style="font-size:0.85rem;">
                                    <?= e($c->syncMode->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?= e($c->syncIntervalMinutes) ?> Min.
                            </td>
                            <td>
                                <?php if ($c->lastSyncRunAt): ?>
                                    <span style="font-size:0.85rem;">
                                        <?= e($c->lastSyncRunAt->format('d.m.Y H:i')) ?>
                                    </span>
                                    <?php if ($c->lastSyncStatus === 'success'): ?>
                                        <span style="color:#16a34a;font-size:0.8rem;display:block;">Erfolgreich</span>
                                    <?php elseif ($c->lastSyncStatus === 'failed'): ?>
                                        <span style="color:#dc2626;font-size:0.8rem;display:block;" title="<?= e($c->lastErrorMessage ?? '') ?>">
                                            Fehlgeschlagen
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.85rem;">Noch nie</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <div style="display:inline-flex;gap:0.35rem;">
                                    <?php if ($canSync): ?>
                                        <form method="post" action="/admin/cmdb/external/<?= e($c->id) ?>/sync-now" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" title="Jetzt Inbound-Sync ausführen">
                                                <?= svg_icon('refresh-cw') ?> Sync
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canManage): ?>
                                        <a href="/admin/cmdb/external/<?= e($c->id) ?>/edit" class="btn btn-secondary btn-sm" title="Bearbeiten">
                                            <?= svg_icon('edit') ?>
                                        </a>
                                        <form method="post" action="/admin/cmdb/external/<?= e($c->id) ?>/toggle" style="margin:0;">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" title="<?= $c->isActive ? 'Pausieren' : 'Aktivieren' ?>">
                                                <?= svg_icon($c->isActive ? 'pause' : 'play') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

