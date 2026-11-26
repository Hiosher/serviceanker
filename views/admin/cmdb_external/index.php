<?php
declare(strict_types=1);

use App\Core\Session;
use App\Models\CmdbExternalConnector;

/**
 * @var list<CmdbExternalConnector> $connectors
 * @var int $pendingQueueCount
 * @var int $openConflictCount
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */

$canManage = Session::hasPermission('cmdb.external.manage')
    && Session::get('role_slug') !== 'revisor';
$canSync = Session::hasPermission('cmdb.external.sync');
$canResolve = Session::hasPermission('cmdb.external.resolve_conflicts');
$csrfToken = Session::getCsrfToken();
$activeCount = count(array_filter($connectors, static fn(CmdbExternalConnector $c): bool => $c->isActive));
?>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Aktive Quellen</div>
        <div class="stat-value"><?= (int) $activeCount ?> / <?= (int) count($connectors) ?></div>
        <div class="stat-meta">Externe Inventarsysteme (CMDB)</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Rückschreib-Warteschlange</div>
        <div class="stat-value<?= $pendingQueueCount > 0 ? ' text-primary' : '' ?>"><?= (int) $pendingQueueCount ?></div>
        <div class="stat-meta">Ausstehende Übertragungen</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Synchronisationskonflikte</div>
        <div class="stat-value<?= $openConflictCount > 0 ? ' text-danger' : '' ?>"><?= (int) $openConflictCount ?></div>
        <div class="stat-meta">Offene Kollisionen</div>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= (int) count($connectors) ?> Quellen</span>
        <div class="action-group">
            <?php if ($canResolve && $openConflictCount > 0): ?>
                <a href="/admin/cmdb/external/conflicts" class="btn btn-secondary btn-sm">
                    <?= svg_icon('alert-triangle') ?> Offene Konflikte (<?= (int) $openConflictCount ?>)
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a href="/admin/cmdb/external/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neuer Connector
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Name &amp; System</th>
                        <th>API-Endpunkt</th>
                        <th>Modus</th>
                        <th>Intervall</th>
                        <th>Letzter Abgleich</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($connectors)): ?>
                        <tr>
                            <td colspan="7" class="empty-cell">
                                Keine externen Inventar-Quellen (CMDB) eingerichtet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($connectors as $c): ?>
                            <tr>
                                <td>
                                    <?php if ($c->isActive): ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Pausiert</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($c->name) ?></strong>
                                    <div class="text-muted adm-int-subtext">
                                        <?= e($c->provider->label()) ?>
                                    </div>
                                </td>
                                <td>
                                    <code class="adm-int-code-chip text-mono"><?= e($c->apiUrl) ?></code>
                                </td>
                                <td>
                                    <?= e($c->syncMode->label()) ?>
                                </td>
                                <td class="text-mono">
                                    <?= (int) $c->syncIntervalMinutes ?> Min.
                                </td>
                                <td>
                                    <?php if ($c->lastSyncRunAt): ?>
                                        <span class="text-mono"><?= e(\App\Core\View::formatLocal($c->lastSyncRunAt, 'd.m.Y H:i')) ?></span>
                                        <?php if ($c->lastSyncStatus === 'success'): ?>
                                            <span class="d-block text-success adm-int-subtext">Erfolgreich</span>
                                        <?php elseif ($c->lastSyncStatus === 'failed'): ?>
                                            <span class="d-block text-danger adm-int-subtext" title="<?= e((string) ($c->lastErrorMessage ?? '')) ?>">
                                                Fehlgeschlagen
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Noch nie</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <div class="action-group">
                                        <?php if ($canSync): ?>
                                            <form method="post" action="/admin/cmdb/external/<?= (int) $c->id ?>/sync-now" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" title="Jetzt Abgleich ausführen">
                                                    <?= svg_icon('refresh-cw') ?> Abgleich
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canManage): ?>
                                            <a href="/admin/cmdb/external/<?= (int) $c->id ?>/edit" class="btn btn-outline btn-sm" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form method="post" action="/admin/cmdb/external/<?= (int) $c->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $c->isActive ? 'Pausieren' : 'Aktivieren' ?>">
                                                    <?= svg_icon($c->isActive ? 'pause' : 'play') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
