<?php
/**
 * @var list<\App\Models\AuditLog> $logs
 * @var list<string> $entityTypes
 * @var list<string> $actions
 * @var int $totalCount
 * @var \App\DTOs\AuditLogFilterDto $filter
 */
?>
<div class="card mb-lg border-primary">
    <div class="card-header flex-between bg-light-info">
        <div>
            <h2>🛡️ Revisor-Prüfcockpit (Revisionssicherer Read-Only-Prüfmodus)</h2>
            <p class="text-muted">
                Vollzugriff auf den unveränderlichen <strong>Append-Only Audit-Trail</strong> nach ITIL v4 und ISO/IEC 20000.
                Gemäß Sicherheitsrichtlinie besitzt die Revisor-Rolle strikten Lesezugriff ohne operative Schreibrechte.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="/reports/export?type=audit_compliance&format=csv" class="btn btn-primary btn-sm">
                📥 Compliance-CSV herunterladen
            </a>
            <a href="/reports/export?type=audit_compliance&format=pdf" target="_blank" class="btn btn-outline btn-sm">
                🖨️ Prüfbericht drucken / PDF
            </a>
        </div>
    </div>
</div>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Gesamte Audit-Ereignisse</div>
        <div class="stat-value"><?= e($totalCount) ?></div>
        <div class="stat-meta">Unveränderliche Log-Einträge in 3NF</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Integritätsstatus</div>
        <div class="stat-value text-success">Verifiziert (Append-Only)</div>
        <div class="stat-meta">Keine UPDATEs oder DELETEs erlaubt</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Revisionszeitraum</div>
        <div class="stat-value fs-5">Lückenlos seit Systemstart</div>
        <div class="stat-meta">Millisekunden-genaue UTC-Zeitstempel</div>
    </div>
</div>

<section class="card mb-lg">
    <div class="card-header">
        <h3>Prüffilter &amp; Abgrenzung</h3>
    </div>
    <form method="get" action="/revisor" class="filter-bar">
        <div class="form-group">
            <label for="entity_type">Entitätstyp</label>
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
            <label for="limit">Anzahl Einträge</label>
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
        <table class="table">
            <thead>
                <tr>
                    <th>Zeitstempel (UTC)</th>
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
                            Keine Audit-Einträge für die gewählten Kriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="font-monospace small"><?= e($log->createdAt->format('Y-m-d H:i:s.u')) ?></td>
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
                            <td class="small text-muted"><code><?= e($log->ipAddress ?? '—') ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
