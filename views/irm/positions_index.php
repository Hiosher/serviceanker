<?php
/**
 * @var list<\App\Models\OrgPosition> $positions
 */
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Organisatorische Stellen (<?= count($positions) ?>)</h2>
        </div>
        <div class="filter-actions">
            <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte &amp; CIs</a>
            <a href="/irm/certification" class="btn btn-sm btn-outline">Rezertifizierung</a>
        </div>
    </div>

    <?php if ($canManage): ?>
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--border-color); background: var(--bg-body);">
        <form method="POST" action="/irm/positions" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 130px; gap: 0.75rem; align-items: end;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="name">Bezeichnung der Stelle *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Senior Controller" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="code">Stellenkürzel (Code) *</label>
                <input type="text" id="code" name="code" class="form-control" placeholder="z. B. POS-FIN-001" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="department">Abteilung / Bereich</label>
                <input type="text" id="department" name="department" class="form-control" placeholder="z. B. Finanzen &amp; Controlling">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="supervisor_position_id">Vorgesetzten-Stelle</label>
                <select id="supervisor_position_id" name="supervisor_position_id" class="form-control" data-searchable="true">
                    <option value="">-- Keine (oberste Führung) --</option>
                    <?php foreach ($positions as $p): ?>
                        <option value="<?= e($p->id) ?>"><?= e($p->name) ?> (<?= e($p->code) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Anlegen</button>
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
                    <th style="text-align: right;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($positions)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding: 2rem;">Noch keine organisatorischen Stellen gepflegt.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($positions as $pos): ?>
                        <tr>
                            <td><span class="text-mono" style="font-weight: 600;"><?= e($pos->code) ?></span></td>
                            <td>
                                <a href="/irm/positions/<?= e($pos->id) ?>" style="font-weight: 600; color: var(--primary);">
                                    <?= e($pos->name) ?>
                                </a>
                                <?php if ($pos->description): ?>
                                    <div class="text-muted" style="font-size: 0.8rem;"><?= e($pos->description) ?></div>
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
                                    <?= e($pos->assignedUsersCount ?? 0) ?> Mitarbeiter
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $pos->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= $pos->isActive ? 'Aktiv' : 'Inaktiv' ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <a href="/irm/positions/<?= e($pos->id) ?>" class="btn btn-xs btn-outline">Details &amp; Soll-Rechte</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
