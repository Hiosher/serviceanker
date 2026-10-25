<?php
/**
 * @var \App\Models\IrmTargetSystemSnapshot $snapshot
 * @var list<\App\Models\IrmTargetSystemSnapshotItem> $items
 */
?>
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">&larr; Zurück zur Übersicht</a>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
        <span class="text-muted">Stichtag: <strong><?= e($snapshot->snapshotDate) ?></strong></span>
        <a href="/irm/certification?ci_id=<?= e($snapshot->ciId) ?>&snapshot_id=<?= e($snapshot->id) ?>&type=soll_ist" class="btn btn-sm btn-primary">
            <?= svg_icon('check-circle') ?> Soll-Ist Rezertifizierung starten
        </a>
    </div>
</div>

<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Ist-Stand Snapshot: <?= e($snapshot->name) ?></h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Anwendung: <strong><?= e($snapshot->ciName) ?></strong> &bull; Dateiname: <code><?= e($snapshot->filename) ?></code> &bull; Importiert am <?= e($snapshot->createdAt->format('d.m.Y H:i')) ?>
            </p>
        </div>
        <div style="display: flex; gap: 1rem; text-align: right;">
            <div>
                <div style="font-size: 1.25rem; font-weight: 700;"><?= count($items) ?></div>
                <small class="text-muted">Zeilen importiert</small>
            </div>
            <div>
                <div style="font-size: 1.25rem; font-weight: 700; color: var(--success);"><?= $snapshot->matchedUsersCount ?></div>
                <small class="text-muted">Benutzer zugeordnet</small>
            </div>
            <div>
                <div style="font-size: 1.25rem; font-weight: 700; color: <?= $snapshot->unmatchedUsersCount > 0 ? 'var(--danger)' : 'var(--text-muted)' ?>;"><?= $snapshot->unmatchedUsersCount ?></div>
                <small class="text-muted">Verwaist (Orphans)</small>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Importierte Berechtigungszeilen (<?= count($items) ?>)</h2>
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
                        <td colspan="6" class="text-center text-muted" style="padding: 2rem;">Keine Datensätze vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr style="<?= $item->matchedUserId === null ? 'background: #fff1f2;' : '' ?>">
                            <td>
                                <code><?= e($item->rawUserIdentifier) ?></code>
                                <?php if ($item->rawAccountName): ?>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->rawAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($item->matchedUserId !== null): ?>
                                    <strong style="color: var(--success);"><?= e($item->matchedUserName) ?></strong>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->matchedUserEmail) ?></div>
                                <?php else: ?>
                                    <span class="badge badge-danger">Verwaist / Unbekanntes Konto</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code><?= e($item->rawEntitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <?php if ($item->matchedEntitlementId !== null): ?>
                                    <strong><?= e($item->matchedEntitlementName) ?></strong>
                                <?php else: ?>
                                    <span class="badge badge-warning">Unzugeordnetes Entitlement</span>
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
