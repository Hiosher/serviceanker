<?php
/**
 * @var \App\Models\OrgPosition $position
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var list<\App\Models\UserPosition> $assignedUsers
 * @var list<\App\Models\IrmEntitlement> $sollEntitlements
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var \App\Models\User|null $supervisor
 */
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin');

$sollIds = array_map(static fn($e) => $e->id, $sollEntitlements);
?>
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <a href="/irm/positions" class="btn btn-sm btn-outline">&larr; Zurück zur Stellenübersicht</a>
    </div>
    <div>
        <span class="badge <?= $position->isActive ? 'badge-success' : 'badge-neutral' ?>">
            <?= $position->isActive ? 'Stelle Aktiv' : 'Stelle Inaktiv' ?>
        </span>
    </div>
</div>

<div class="grid-two-col" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem;">
    <!-- 1. Stammdaten der Stelle -->
    <div class="card">
        <div class="card-header">
            <h2>Stammdaten der Stelle</h2>
        </div>
        <form method="POST" action="/irm/positions/<?= e($position->id) ?>" style="padding: 1.25rem;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div style="margin-bottom: 1rem;">
                <label for="name" class="stat-label">Bezeichnung</label>
                <input type="text" id="name" name="name" class="input" value="<?= e($position->name) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
            </div>
            <div style="margin-bottom: 1rem;">
                <label for="code" class="stat-label">Stellenkürzel (Code)</label>
                <input type="text" id="code" name="code" class="input" value="<?= e($position->code) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
            </div>
            <div style="margin-bottom: 1rem;">
                <label for="department" class="stat-label">Abteilung / Bereich</label>
                <input type="text" id="department" name="department" class="input" value="<?= e($position->department ?? '') ?>" <?= !$canManage ? 'disabled' : '' ?>>
            </div>
            <div style="margin-bottom: 1rem;">
                <label for="supervisor_position_id" class="stat-label">Disziplinarischer Vorgesetzter (Übergeordnete Stelle)</label>
                <select id="supervisor_position_id" name="supervisor_position_id" class="input" <?= !$canManage ? 'disabled' : '' ?>>
                    <option value="">-- Keine (oberste Führungsebene) --</option>
                    <?php foreach ($allPositions as $p): ?>
                        <?php if ($p->id !== $position->id): ?>
                            <option value="<?= e($p->id) ?>" <?= $position->supervisorPositionId === $p->id ? 'selected' : '' ?>>
                                <?= e($p->name) ?> (<?= e($p->code) ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <?php if ($supervisor !== null): ?>
                    <small class="text-muted" style="display: block; margin-top: 0.25rem;">
                        Aktuell zuständige Führungskraft: <strong><?= e($supervisor->fullName()) ?></strong> (<?= e($supervisor->email) ?>)
                    </small>
                <?php endif; ?>
            </div>
            <div style="margin-bottom: 1.25rem;">
                <label for="description" class="stat-label">Beschreibung / Aufgabenprofil</label>
                <textarea id="description" name="description" class="input" rows="3" <?= !$canManage ? 'disabled' : '' ?>><?= e($position->description ?? '') ?></textarea>
            </div>
            <div style="margin-bottom: 1.25rem;">
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="is_active" value="1" <?= $position->isActive ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                    <span>Stelle ist aktiv und besetzbar</span>
                </label>
            </div>
            <?php if ($canManage): ?>
                <div style="display: flex; justify-content: space-between;">
                    <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <!-- 2. Zugeordnete Mitarbeiter -->
    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h2>Aktuelle Stelleninhaber (<?= count($assignedUsers) ?>)</h2>
        </div>
        
        <?php if ($canManage): ?>
        <div style="padding: 1rem; border-bottom: 1px solid var(--border-color); background: var(--bg-body);">
            <form method="POST" action="/irm/positions/<?= e($position->id) ?>/assign" style="display: grid; grid-template-columns: 2fr 1fr 100px; gap: 0.5rem; align-items: end;">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div>
                    <label for="user_id" class="stat-label">Mitarbeiter zuweisen (Joiner)</label>
                    <select id="user_id" name="user_id" class="input" required>
                        <option value="">-- Mitarbeiter wählen --</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= e($u->id) ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="valid_from" class="stat-label">Gültig ab</label>
                    <input type="date" id="valid_from" name="valid_from" class="input" value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm btn-primary" style="width: 100%;">Zuweisen</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Mitarbeiter</th>
                        <th>Rolle</th>
                        <th>Gültig ab</th>
                        <th>Gültig bis</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($assignedUsers)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted" style="padding: 1.5rem;">Aktuell keine Mitarbeiter auf dieser Stelle besetzt.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($assignedUsers as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->userName) ?></strong>
                                    <?php if ($up->isPrimary): ?>
                                        <span class="badge badge-success" style="font-size: 0.65rem; margin-left: 0.35rem;">Primär</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td><?= e($up->validFrom) ?></td>
                                <td><?= e($up->validUntil ?? 'Unbefristet') ?></td>
                                <td>
                                    <?php $isNowActive = ($up->validUntil === null || $up->validUntil >= date('Y-m-d')); ?>
                                    <span class="badge <?= $isNowActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isNowActive ? 'Besetzt' : 'Beendet' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 3. Sollkonzept (Soll-Matrix für diese Stelle) -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Sollkonzept: Standard-Berechtigungen dieser Stelle</h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Mitarbeiter auf dieser Stelle erben automatisch alle hier aktivierten Berechtigungen.
            </p>
        </div>
    </div>

    <form method="POST" action="/irm/positions/<?= e($position->id) ?>/sync-entitlements">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width: 40px;">Soll</th>
                        <th>Anwendung / CI</th>
                        <th>Berechtigung (Name)</th>
                        <th>Technische Kennung</th>
                        <th>Risikostufe</th>
                        <th>Provisionierung</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allEntitlements)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted" style="padding: 2rem;">Noch keine Berechtigungen an CIs definiert.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allEntitlements as $ent): ?>
                            <?php $checked = in_array($ent->id, $sollIds, true); ?>
                            <tr style="<?= $checked ? 'background: #f0fdf4;' : '' ?>">
                                <td>
                                    <input type="checkbox" name="entitlement_ids[]" value="<?= e($ent->id) ?>" <?= $checked ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                                </td>
                                <td><strong><?= e($ent->ciName ?? '–') ?></strong></td>
                                <td><?= e($ent->name) ?></td>
                                <td><code class="text-mono"><?= e($ent->identifier) ?></code></td>
                                <td>
                                    <span class="badge <?= $ent->riskLevel->badgeClass() ?>">
                                        <?= $ent->riskLevel->label() ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= $ent->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= $ent->provisioningType->label() ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canManage && !empty($allEntitlements)): ?>
            <div style="padding: 1.25rem; border-top: 1px solid var(--border-color); text-align: right;">
                <button type="submit" class="btn btn-primary">Sollkonzept speichern</button>
            </div>
        <?php endif; ?>
    </form>
</div>
