<?php
/**
 * @var \App\Models\OrgPosition $position
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var list<\App\Models\UserPosition> $assignedUsers
 * @var list<\App\Models\IrmEntitlement> $sollEntitlements
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var \App\Models\User|null $supervisor
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 * @var string|null $listUrl
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$listUrl = (string) ($listUrl ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings?tab=positions'));
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings');

$sollIds = array_map(static fn($e) => $e->id, $sollEntitlements);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="<?= e($listUrl) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= $isIrmEnabled ? 'Zurück zur Stellenübersicht' : 'Zurück zu den Systemeinstellungen' ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <span class="badge <?= $position->isActive ? 'badge-success' : 'badge-neutral' ?>">
            <?= $position->isActive ? 'Stelle aktiv' : 'Stelle inaktiv' ?>
        </span>
        <?php if ($canManage): ?>
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/delete" data-confirm="Möchtest du die Stelle '<?= e($position->name) ?>' wirklich löschen?">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-sm btn-outline text-danger">
                    <?= svg_icon('trash') ?> Stelle löschen
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header">
            <h2>Stammdaten der Stelle</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="name">Bezeichnung *</label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($position->name) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="code">Stellenkürzel (Code) *</label>
                    <input type="text" id="code" name="code" class="form-control" value="<?= e($position->code) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="department">Abteilung / Bereich</label>
                    <input type="text" id="department" name="department" class="form-control" value="<?= e($position->department ?? '') ?>" <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="supervisor_position_id">Disziplinarischer Vorgesetzter (Übergeordnete Stelle)</label>
                    <select id="supervisor_position_id" name="supervisor_position_id" class="form-control" data-searchable="true" <?= !$canManage ? 'disabled' : '' ?>>
                        <option value="">-- Keine (oberste Führungsebene) --</option>
                        <?php foreach ($allPositions as $p): ?>
                            <?php if ($p->id !== $position->id): ?>
                                <option value="<?= (int) $p->id ?>" <?= $position->supervisorPositionId === $p->id ? 'selected' : '' ?>>
                                    <?= e($p->name) ?> (<?= e($p->code) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($supervisor !== null): ?>
                        <small class="text-muted d-block">
                            Aktuell zuständige Führungskraft: <strong><?= e($supervisor->fullName()) ?></strong> (<?= e($supervisor->email) ?>)
                        </small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="description">Beschreibung / Aufgabenprofil</label>
                    <textarea id="description" name="description" class="form-control" rows="3" <?= !$canManage ? 'disabled' : '' ?>><?= e($position->description ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label class="irm-checkbox-label">
                        <input type="checkbox" name="is_active" value="1" <?= $position->isActive ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                        <span>Stelle ist aktiv und besetzbar</span>
                    </label>
                </div>
                <?php if ($canManage): ?>
                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h2>Aktuelle Stelleninhaber (<?= (int) count($assignedUsers) ?>)</h2>
        </div>

        <?php if ($canManage): ?>
        <div class="irm-card-section">
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/assign" class="irm-assign-grid">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group mb-0">
                    <label for="user_id">Mitarbeiter zuweisen (Eintritt / Joiner) *</label>
                    <select id="user_id" name="user_id" class="form-control" data-searchable="true" required>
                        <option value="">-- Mitarbeiter wählen --</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="valid_from">Gültig ab</label>
                    <input type="date" id="valid_from" name="valid_from" class="form-control" value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm btn-secondary irm-btn-block">Zuweisen</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Mitarbeiter</th>
                        <th>Abteilung</th>
                        <th>Gültig ab</th>
                        <th>Gültig bis</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($assignedUsers)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell">Aktuell keine Mitarbeiter auf dieser Stelle besetzt.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($assignedUsers as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->userName) ?></strong>
                                    <?php if ($up->isPrimary): ?>
                                        <span class="badge badge-success">Primär</span>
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

<?php if ($isIrmEnabled): ?>
<div class="card">
    <div class="card-header">
        <h2>Sollkonzept: Standard-Berechtigungen dieser Stelle</h2>
    </div>

    <form method="POST" action="/irm/positions/<?= (int) $position->id ?>/sync-entitlements">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="irm-col-check">Soll</th>
                        <th>Anwendung / System (CI)</th>
                        <th>Berechtigung (Name)</th>
                        <th>Technische Kennung</th>
                        <th>Risikostufe</th>
                        <th>Bereitstellung</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allEntitlements)): ?>
                        <tr>
                            <td colspan="6" class="empty-cell">Noch keine Berechtigungen an Systemen (CIs) definiert.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allEntitlements as $ent): ?>
                            <?php $checked = in_array($ent->id, $sollIds, true); ?>
                            <tr class="<?= $checked ? 'irm-row-confirmed' : '' ?>">
                                <td>
                                    <input type="checkbox" name="entitlement_ids[]" value="<?= (int) $ent->id ?>" <?= $checked ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                                </td>
                                <td><strong><?= e($ent->ciName ?? '–') ?></strong></td>
                                <td><?= e($ent->name) ?></td>
                                <td><code class="text-mono"><?= e($ent->identifier) ?></code></td>
                                <td>
                                    <span class="badge <?= e($ent->riskLevel->badgeClass()) ?>">
                                        <?= e($ent->riskLevel->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= $ent->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= e($ent->provisioningType->label()) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canManage && !empty($allEntitlements)): ?>
            <div class="irm-card-footer-end">
                <button type="submit" class="btn btn-secondary">Sollkonzept speichern</button>
            </div>
        <?php endif; ?>
    </form>
</div>
<?php endif; ?>
