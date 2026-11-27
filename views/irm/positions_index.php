<?php
/**
 * @var list<\App\Models\OrgPosition> $positions
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($positions) ?> Stellen</span>
    </div>
    <?php if ($isIrmEnabled): ?>
        <div class="page-toolbar-right action-group">
            <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte &amp; Systeme (CIs)</a>
            <a href="/irm/certification" class="btn btn-sm btn-outline">Rezertifizierung</a>
        </div>
    <?php endif; ?>
</div>

<div class="card">

    <?php if ($canManage): ?>
    <div class="irm-card-section">
        <form method="POST" action="<?= e($basePositionPath) ?>" class="irm-inline-create-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0">
                <label for="name">Bezeichnung der Stelle *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Senior Controller" required>
            </div>
            <div class="form-group mb-0">
                <label for="code">Stellenkürzel (Code) *</label>
                <input type="text" id="code" name="code" class="form-control" placeholder="z. B. POS-FIN-001" required>
            </div>
            <div class="form-group mb-0">
                <label for="department">Abteilung / Bereich</label>
                <input type="text" id="department" name="department" class="form-control" placeholder="z. B. Finanzen &amp; Controlling">
            </div>
            <div class="form-group mb-0">
                <label for="supervisor_position_id">Vorgesetzten-Stelle</label>
                <select id="supervisor_position_id" name="supervisor_position_id" class="form-control" data-searchable="true">
                    <option value="">-- Keine (oberste Führung) --</option>
                    <?php foreach ($positions as $p): ?>
                        <option value="<?= (int) $p->id ?>"><?= e($p->name) ?> (<?= e($p->code) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary irm-btn-block">Anlegen</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Kürzel</th>
                    <th>Stellenbezeichnung</th>
                    <th>Abteilung</th>
                    <th>Übergeordnete Führungskraft-Stelle</th>
                    <th>Aktive Besetzung</th>
                    <th>Status</th>
                    <th class="text-right">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($positions)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">Noch keine organisatorischen Stellen gepflegt.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($positions as $pos): ?>
                        <tr>
                            <td><span class="text-mono fw-bold"><?= e($pos->code) ?></span></td>
                            <td>
                                <a href="<?= e($basePositionPath) ?>/<?= (int) $pos->id ?>" class="irm-link-strong">
                                    <?= e($pos->name) ?>
                                </a>
                                <?php if ($pos->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($pos->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($pos->department ?? '–') ?></td>
                            <td>
                                <?php if ($pos->supervisorPositionName): ?>
                                    <span><?= e($pos->supervisorPositionName) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= ($pos->assignedUsersCount ?? 0) > 0 ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= (int) ($pos->assignedUsersCount ?? 0) ?> Mitarbeiter
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $pos->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= $pos->isActive ? 'Aktiv' : 'Inaktiv' ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="<?= e($basePositionPath) ?>/<?= (int) $pos->id ?>" class="btn btn-xs btn-outline">
                                    <?= $isIrmEnabled ? 'Details &amp; Soll-Rechte' : 'Details &amp; Besetzung' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
