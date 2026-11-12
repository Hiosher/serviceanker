<?php
/**
 * @var \App\Models\IrmTargetSystemSnapshot $snapshot
 * @var list<\App\Models\IrmTargetSystemSnapshotItem> $items
 */
?>
<div class="irm-page-toolbar">
    <div>
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>
    <div class="action-group">
        <span class="text-muted">Stichtag: <strong><?= e($snapshot->snapshotDate) ?></strong></span>
        <a href="/irm/certification?ci_id=<?= (int) $snapshot->ciId ?>&amp;snapshot_id=<?= (int) $snapshot->id ?>&amp;type=soll_ist" class="btn btn-sm btn-primary">
            <?= svg_icon('check-circle') ?> Soll-Ist-Rezertifizierung starten
        </a>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Ist-Stand-Aufnahme (Snapshot): <?= e($snapshot->name) ?></h2>
    </div>
    <div class="card-body">
        <div class="irm-snapshot-meta">
            <div class="text-muted">
                Anwendung / System (CI): <strong><?= e($snapshot->ciName) ?></strong> &bull;
                Dateiname: <code class="text-mono"><?= e($snapshot->filename) ?></code> &bull;
                Importiert am <?= e($snapshot->createdAt->format('d.m.Y H:i')) ?>
            </div>
            <div class="irm-snapshot-kpis">
                <div>
                    <div class="irm-snapshot-kpi-val"><?= (int) count($items) ?></div>
                    <small class="text-muted">Zeilen importiert</small>
                </div>
                <div>
                    <div class="irm-snapshot-kpi-val text-success"><?= (int) $snapshot->matchedUsersCount ?></div>
                    <small class="text-muted">Benutzer zugeordnet</small>
                </div>
                <div>
                    <div class="irm-snapshot-kpi-val <?= $snapshot->unmatchedUsersCount > 0 ? 'text-danger' : 'text-muted' ?>"><?= (int) $snapshot->unmatchedUsersCount ?></div>
                    <small class="text-muted">Verwaiste Konten (Orphans)</small>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Importierte Berechtigungszeilen (<?= (int) count($items) ?>)</h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Roh-Benutzer (Import)</th>
                    <th>Zugeordneter Mitarbeiter</th>
                    <th>Roh-Berechtigung (Import)</th>
                    <th>Zugeordnete Berechtigung</th>
                    <th>Kontostatus</th>
                    <th>Gültig bis</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell">Keine Datensätze vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr class="<?= $item->matchedUserId === null ? 'irm-row-danger' : '' ?>">
                            <td>
                                <code class="text-mono"><?= e($item->rawUserIdentifier) ?></code>
                                <?php if ($item->rawAccountName): ?>
                                    <div class="text-muted irm-subtext"><?= e($item->rawAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($item->matchedUserId !== null): ?>
                                    <strong class="text-success"><?= e($item->matchedUserName) ?></strong>
                                    <div class="text-muted irm-subtext"><?= e($item->matchedUserEmail) ?></div>
                                <?php else: ?>
                                    <span class="badge badge-danger">Verwaist / Unbekanntes Konto</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code class="text-mono"><?= e($item->rawEntitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <?php if ($item->matchedEntitlementId !== null): ?>
                                    <strong><?= e($item->matchedEntitlementName) ?></strong>
                                <?php else: ?>
                                    <span class="badge badge-warning">Unzugeordnete Berechtigung</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($item->rawAccountStatus ?? '–') ?></td>
                            <td><?= e($item->rawValidUntil ?? 'Unbefristet') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
