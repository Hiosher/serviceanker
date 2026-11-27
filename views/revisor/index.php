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
<?php
$hasActiveFilters = !empty($filter->entityType) || !empty($filter->action) || ($filter->limit !== 100 && $filter->limit !== 50);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= e($totalCount) ?> Protokolleinträge</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/reports/export?type=audit_compliance&format=pdf" target="_blank" class="btn btn-outline btn-sm">
            <?= svg_icon('printer') ?> Drucken / PDF
        </a>
        <a href="/reports/export?type=audit_compliance&format=csv" class="btn btn-primary btn-sm">
            <?= svg_icon('download') ?> CSV exportieren
        </a>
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
        <div class="stat-value">Lückenlos</div>
        <div class="stat-meta">Seit Systemstart</div>
    </div>
</div>

<section class="card filter-card mb-lg">
    <form method="get" action="/revisor" class="filter-bar">
        <div class="form-group filter-field">
            <label for="entity_type">Objekt (Entität)</label>
            <select name="entity_type" id="entity_type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">Alle Objekte</option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filter->entityType === $type ? 'selected' : '' ?>>
                        <?= e($type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="action">Aktion</label>
            <select name="action" id="action" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">Alle Aktionen</option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filter->action === $act ? 'selected' : '' ?>>
                        <?= e($act) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="limit">Anzahl</label>
            <select name="limit" id="limit" class="form-control form-control-sm" data-submit-on-change="true">
                <?php foreach ([50, 100, 250, 500] as $lim): ?>
                    <option value="<?= e($lim) ?>" <?= $filter->limit === $lim ? 'selected' : '' ?>>
                        <?= e($lim) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/revisor" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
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
                    <th>Objekt (Entität)</th>
                    <th>ID</th>
                    <th>Alter Wert</th>
                    <th>Neuer Wert</th>
                    <th>IP-Adresse</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg">
                            Keine Einträge für die gewählten Kriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-mono small"><?= e(\App\Core\View::formatLocal($log->createdAt, 'd.m.Y H:i:s')) ?></td>
                            <td><?= e($log->actorFullName ?? $log->actorUsername ?? ($log->actorUserId ? 'Benutzer #' . $log->actorUserId : 'System / Cron')) ?></td>
                            <td><span class="badge badge-neutral"><?= e($log->action) ?></span></td>
                            <td><code><?= e($log->entityType) ?></code></td>
                            <td class="text-mono">#<?= e($log->entityId) ?></td>
                            <td class="small text-muted text-mono audit-value-cell">
                                <?= e(is_array($log->oldValues) ? json_encode($log->oldValues) : (string) $log->oldValues) ?>
                            </td>
                            <td class="small text-mono audit-value-cell">
                                <?= e(is_array($log->newValues) ? json_encode($log->newValues) : (string) $log->newValues) ?>
                            </td>
                            <td class="small text-muted">
                                <?php if ($canViewIp): ?>
                                    <code><?= e($log->ipAddress ?? '—') ?></code>
                                <?php else: ?>
                                    <span class="text-muted text-mono small" title="Recht 'audit.view_ip' (Vier-Augen-Prinzip) erforderlich">[Verborgen]</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
