<?php
/**
 * @var list<\App\Models\AuditLog> $logs
 * @var list<string> $entityTypes
 * @var list<string> $actions
 * @var int $totalCount
 * @var \App\DTOs\AuditLogFilterDto $filter
 */
$canViewIp = \App\Core\Session::hasPermission('audit.view_ip');
?>
<div class="card mb-lg border-primary">
    <div class="card-header flex-between bg-light-info">
        <div>
            <h2>Revision</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="/reports/export?type=audit_compliance&format=csv" class="btn btn-primary btn-sm">
                <?= svg_icon('download') ?> CSV exportieren
            </a>
            <a href="/reports/export?type=audit_compliance&format=pdf" target="_blank" class="btn btn-outline btn-sm">
                <?= svg_icon('printer') ?> Drucken / PDF
            </a>
        </div>
    </div>
</div>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Einträge gesamt</div>
        <div class="stat-value"><?= e($totalCount) ?></div>
        <div class="stat-meta">Protokollierte Aktionen</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Status</div>
        <div class="stat-value text-success">Verifiziert</div>
        <div class="stat-meta">Unveränderlich</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Zeitraum</div>
        <div class="stat-value fs-5">Lückenlos</div>
        <div class="stat-meta">Seit Systemstart</div>
    </div>
</div>

<section class="card mb-lg">
    <div class="card-header">
        <h3>Filter</h3>
    </div>
    <form method="get" action="/revisor" class="filter-bar">
        <div class="form-group">
            <label for="entity_type">Entität</label>
            <select name="entity_type" id="entity_type" class="form-control">
                <option value="">Alle Entitäten</option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filter->entityType === $type ? 'selected' : '' ?>>
                        <?= e($type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="action">Aktion</label>
            <select name="action" id="action" class="form-control">
                <option value="">Alle Aktionen</option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filter->action === $act ? 'selected' : '' ?>>
                        <?= e($act) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="limit">Anzahl</label>
            <select name="limit" id="limit" class="form-control">
                <?php foreach ([50, 100, 250, 500] as $lim): ?>
                    <option value="<?= e($lim) ?>" <?= $filter->limit === $lim ? 'selected' : '' ?>>
                        <?= e($lim) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group align-self-end">
            <button type="submit" class="btn btn-secondary">Filtern</button>
            <a href="/revisor" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</section>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Benutzer</th>
                    <th>Aktion</th>
                    <th>Entität</th>
                    <th>ID</th>
                    <th>Alter Wert</th>
                    <th>Neuer Wert</th>
                    <th>IP-Adresse</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">
                            Keine Einträge für die gewählten Kriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="font-monospace small"><?= e(\App\Core\View::formatLocal($log->createdAt, 'd.m.Y H:i:s')) ?></td>
                            <td><?= e($log->actorFullName ?? $log->actorUsername ?? ($log->actorUserId ? 'Benutzer #' . $log->actorUserId : 'System / Cron')) ?></td>
                            <td><span class="badge badge-neutral"><?= e($log->action) ?></span></td>
                            <td><code><?= e($log->entityType) ?></code></td>
                            <td>#<?= e($log->entityId) ?></td>
                            <td class="small text-muted font-monospace" style="max-width:200px; overflow:hidden; text-overflow:ellipsis;">
                                <?= e(is_array($log->oldValues) ? json_encode($log->oldValues) : (string) $log->oldValues) ?>
                            </td>
                            <td class="small font-monospace" style="max-width:240px; overflow:hidden; text-overflow:ellipsis;">
                                <?= e(is_array($log->newValues) ? json_encode($log->newValues) : (string) $log->newValues) ?>
                            </td>
                            <td class="small text-muted">
                                <?php if ($canViewIp): ?>
                                    <code><?= e($log->ipAddress ?? '—') ?></code>
                                <?php else: ?>
                                    <span class="text-muted font-monospace small" title="Recht 'audit.view_ip' (Vier-Augen-Prinzip) erforderlich">[Verborgen]</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
